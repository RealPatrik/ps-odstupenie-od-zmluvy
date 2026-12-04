<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class WithdrawalMail
{
    const MAX_ATTEMPTS = 5;

    public static function parseNotificationRecipients($value): ?array
    {
        if (!is_string($value)) {
            return null;
        }

        $recipients = [];
        foreach (explode(',', $value) as $entry) {
            $address = trim($entry);
            if ($address === '') {
                continue;
            }
            if (!Validate::isEmail($address)) {
                return null;
            }
            $key = strtolower($address);
            if (!isset($recipients[$key])) {
                $recipients[$key] = $address;
            }
        }

        return array_values($recipients);
    }

    public static function send($shopId, $langId, $template, $subject, array $values, $to)
    {
        if (!Validate::isEmail($to)
            || (int) Configuration::get('PS_MAIL_METHOD', null, null, $shopId) === Mail::METHOD_DISABLE) {
            return false;
        }

        $replacements = [];
        foreach ($values as $key => $value) {
            $html = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $replacements[$key] = strtr($html, ['{' => '&#123;', '}' => '&#125;']);
        }
        foreach ($values as $key => $value) {
            $replacements['{plain_' . substr($key, 1)] = $value;
        }

        try {
            return (bool) Mail::send(
                $langId,
                $template,
                $subject,
                $replacements,
                $to,
                null,
                null,
                null,
                null,
                null,
                _PS_MODULE_DIR_ . 'odstupenieodzmluvy/mails/',
                false,
                $shopId
            );
        } catch (Throwable $exception) {
            return false;
        }
    }

    public static function deliver($id, $recipient)
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . WithdrawalCases::TABLE;
        $role = self::role($recipient);
        $lease = bin2hex(random_bytes(16));
        $now = gmdate('Y-m-d H:i:s');
        $leaseUntil = gmdate('Y-m-d H:i:s', time() + 900);

        // A worker that stops unexpectedly releases its claim when the lease expires.
        $db->execute(
            'UPDATE `' . $table . '`
             SET ' . $role . '_next = "' . $leaseUntil . '", ' . $role . '_lease = "' . $lease . '"
             WHERE id_withdrawal = ' . (int) $id . ' AND ' . $role . '_state IN ("pending", "failed")
             AND ' . $role . '_attempts < ' . self::MAX_ATTEMPTS . '
             AND (' . $role . '_next IS NULL OR ' . $role . '_next <= "' . $now . '")',
            false
        );
        if ($db->Affected_Rows() !== 1) {
            return;
        }

        $case = WithdrawalCases::get($id);
        $shopId = (int) $case['id_shop'];
        $number = WithdrawalCases::reference($case['id_withdrawal']);
        $subject = ($role === 'customer' ? 'Potvrdenie odstúpenia od zmluvy ' : 'Nové odstúpenie od zmluvy ') . $number;
        $instructions = $role === 'customer' ? Configuration::get(Odstupenieodzmluvy::CONFIG_INSTRUCTIONS, null, null, $shopId) : '';
        $orderDetails = (string) ($case['order_details'] ?? '');
        $values = [
            '{number}' => $number,
            '{submitted_at}' => WithdrawalCases::dateLabel($case['created_at'], $shopId),
            '{first_name}' => $case['first_name'],
            '{last_name}' => $case['last_name'],
            '{order_reference}' => $case['order_reference'] !== '' ? $case['order_reference'] : 'Neuvedené',
            '{order_details}' => $orderDetails !== '' ? "Doplňujúce údaje k objednávke: " . $orderDetails : '',
            '{email}' => $case['email'],
            '{withdrawal_content}' => $case['content'],
            '{instructions}' => (string) $instructions,
            '{shop}' => (string) Configuration::get('PS_SHOP_NAME', null, null, $shopId),
        ];
        $claim = 'id_withdrawal = ' . (int) $id . ' AND ' . $role . '_lease = "' . $lease . '"';
        $sent = $role === 'customer'
            ? self::send($shopId, (int) $case['id_lang'], 'odzw_customer', $subject, $values, $case['email'])
            : self::sendAdminNotifications($case, $subject, $values, $claim);

        $delivery = [
            $role . '_state' => $sent ? 'sent' : 'failed',
            $role . '_attempts' => (int) $case[$role . '_attempts'] + 1,
            $role . '_next' => $sent ? null : gmdate('Y-m-d H:i:s', time() + 300),
            $role . '_lease' => null,
        ];
        if ($role === 'admin' && $sent) {
            $delivery['admin_sent_recipients'] = null;
        }
        $db->update(WithdrawalCases::TABLE, $delivery, $claim, 0, true, false);

        if (!$sent) {
            PrestaShopLogger::addLog('Odstúpenie od zmluvy: PrestaShop neprijal e-mail (' . $role . ', ' . $number . ').', 3);
        }
    }

    private static function sendAdminNotifications(array $case, $subject, array $values, $claim): bool
    {
        $shopId = (int) $case['id_shop'];
        $langId = (int) $case['id_lang'];
        $addresses = self::parseNotificationRecipients((string) Configuration::get(Odstupenieodzmluvy::CONFIG_EMAIL, null, null, $shopId));
        if ($addresses === []) {
            $addresses = self::parseNotificationRecipients((string) Configuration::get('PS_SHOP_EMAIL', null, null, $shopId));
        }
        if (!$addresses) {
            return false;
        }

        $db = Db::getInstance();
        $completed = array_fill_keys(array_filter(explode(',', (string) ($case['admin_sent_recipients'] ?? ''))), true);
        $sent = true;
        foreach ($addresses as $address) {
            $key = hash('sha256', strtolower($address));
            if (isset($completed[$key])) {
                continue;
            }
            if (!self::send($shopId, $langId, 'odzw_admin', $subject, $values, $address)) {
                $sent = false;
                continue;
            }

            // Record each accepted recipient before attempting the next address.
            $completed[$key] = true;
            $recorded = $db->update(WithdrawalCases::TABLE, [
                'admin_sent_recipients' => pSQL(implode(',', array_keys($completed))),
                'admin_next' => gmdate('Y-m-d H:i:s', time() + 900),
            ], $claim, 0, false, false);
            if (!$recorded || $db->Affected_Rows() !== 1) {
                return false;
            }
        }

        return $sent;
    }

    public static function retry($id, $recipient)
    {
        $role = self::role($recipient);
        Db::getInstance()->update(WithdrawalCases::TABLE, [
            $role . '_next' => null,
            $role . '_attempts' => 0,
            $role . '_lease' => null,
        ], 'id_withdrawal = ' . (int) $id . ' AND ' . $role . '_state IN ("pending", "failed")
             AND (' . $role . '_lease IS NULL OR ' . $role . '_next <= "' . gmdate('Y-m-d H:i:s') . '")',
            0, true, false);
        self::deliver($id, $role);
    }

    public static function drain($shopId)
    {
        foreach (['customer', 'admin'] as $role) {
            $rows = Db::getInstance()->executeS(
                'SELECT id_withdrawal FROM `' . _DB_PREFIX_ . WithdrawalCases::TABLE . '`
                 WHERE id_shop = ' . (int) $shopId . ' AND ' . $role . '_state IN ("pending", "failed")
                 AND ' . $role . '_attempts < ' . self::MAX_ATTEMPTS . '
                 AND (' . $role . '_next IS NULL OR ' . $role . '_next <= "' . gmdate('Y-m-d H:i:s') . '")
                 ORDER BY id_withdrawal LIMIT 30',
                true,
                false
            );
            foreach ($rows ?: [] as $row) {
                self::deliver((int) $row['id_withdrawal'], $role);
            }
        }
    }

    private static function role($recipient)
    {
        if (!in_array($recipient, ['customer', 'admin'], true)) {
            throw new InvalidArgumentException('Invalid withdrawal mail recipient');
        }

        return $recipient;
    }
}
