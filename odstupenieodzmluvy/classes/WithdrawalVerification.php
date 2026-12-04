<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class WithdrawalVerification
{
    const TABLE = 'odzw_verification';
    const RATE_TABLE = 'odzw_rate_limit';

    public static function install()
    {
        $db = Db::getInstance();

        return $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            id_shop INT UNSIGNED NOT NULL,
            id_order INT UNSIGNED NOT NULL,
            browser_key CHAR(64) NOT NULL DEFAULT "",
            identity_key CHAR(64) NOT NULL DEFAULT "",
            code_hash CHAR(64) NOT NULL DEFAULT "",
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            sent_at INT UNSIGNED NOT NULL DEFAULT 0,
            verified_until INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id_shop, id_order),
            KEY by_sent_at (sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
            && $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::RATE_TABLE . '` (
                bucket_key CHAR(64) NOT NULL,
                expires_at INT UNSIGNED NOT NULL,
                attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (bucket_key, expires_at),
                KEY by_expiry (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public static function request(Order $order, $email, $deliveryAddress, $csrf, $langId)
    {
        $shopId = (int) $order->id_shop;
        $id = (int) $order->id;
        $db = Db::getInstance();
        $now = time();
        $db->insert(self::TABLE, ['id_shop' => $shopId, 'id_order' => $id], false, false, Db::INSERT_IGNORE);

        $code = (string) random_int(100000, 999999);
        $db->update(self::TABLE, [
            'browser_key' => self::browserKey($csrf),
            'identity_key' => self::identityKey($email, $csrf),
            'code_hash' => hash_hmac('sha256', $code, $csrf),
            'attempts' => 0,
            'sent_at' => $now,
            'verified_until' => 0,
        ], self::selection($shopId, $id) . ' AND sent_at <= ' . ($now - 90) . ' AND verified_until <= ' . $now,
            0, false, false);

        if ($db->Affected_Rows() === 1) {
            WithdrawalMail::send($shopId, $langId, 'odzw_verification', 'Overovací kód objednávky', [
                '{code}' => $code,
            ], $deliveryAddress);
        }
    }

    public static function verify(Order $order, $email, $csrf, $code)
    {
        if (!preg_match('/\A[0-9]{6}\z/D', $code)) {
            return false;
        }

        $db = Db::getInstance();
        $table = _DB_PREFIX_ . self::TABLE;
        $now = time();
        $where = self::browserSelection($order, $email, $csrf)
            . ' AND attempts < 5 AND code_hash <> "" AND sent_at >= ' . ($now - 600);
        $db->update(self::TABLE, [
            'verified_until' => $now + 1800,
            'code_hash' => '',
        ], $where . ' AND code_hash = "' . hash_hmac('sha256', $code, $csrf) . '"', 0, false, false);
        if ($db->Affected_Rows() === 1) {
            return true;
        }

        $db->execute('UPDATE `' . $table . '` SET attempts = attempts + 1 WHERE ' . $where, false);

        return false;
    }

    public static function isVerified(Order $order, $email, $csrf)
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE ' . self::browserSelection($order, $email, $csrf) . ' AND verified_until > ' . time(),
            false
        );
    }

    public static function createItemGrant(Order $order, $email, $csrf, $method)
    {
        $expires = time() + 1800;

        return $method . ':' . $expires . ':' . self::signItemGrant($order, $email, $csrf, $method, $expires);
    }

    public static function acceptsItemGrant(Order $order, $email, $csrf, $grant, array $enabled)
    {
        if (!preg_match('/\A(postcode|basic):([0-9]{1,10}):([0-9a-f]{64})\z/', $grant, $parts)
            || !isset($enabled[$parts[1]]) || (int) $parts[2] <= time()) {
            return false;
        }

        return hash_equals(self::signItemGrant($order, $email, $csrf, $parts[1], $parts[2]), $parts[3]);
    }

    private static function signItemGrant(Order $order, $email, $csrf, $method, $expires)
    {
        $scope = implode(':', [
            'odzw-items', (int) $order->id_shop, (int) $order->id,
            self::identityKey($email, $csrf), $method, $expires,
        ]);

        return hash_hmac('sha256', $scope, _COOKIE_KEY_);
    }

    public static function allowPublicAction($shopId, $action, $limit, $orderId = null)
    {
        $db = Db::getInstance();
        $now = time();
        $expiry = $now - ($now % 600) + 600;
        $subject = $orderId === null ? Tools::getRemoteAddr() : 'order:' . (int) $orderId;
        $key = hash_hmac('sha256', (int) $shopId . ':' . $action . ':' . $subject, _COOKIE_KEY_);
        $table = _DB_PREFIX_ . self::RATE_TABLE;
        if (!$db->execute('INSERT INTO `' . $table . '` (bucket_key, expires_at) VALUES ("' . $key . '", ' . $expiry . ')
                           ON DUPLICATE KEY UPDATE attempts = LEAST(attempts + 1, 65535)', false)) {
            return false;
        }

        $attempts = (int) $db->getValue('SELECT attempts FROM `' . $table . '`
            WHERE bucket_key = "' . $key . '" AND expires_at = ' . $expiry, false);

        return $attempts > 0 && $attempts <= $limit;
    }

    public static function purge()
    {
        Db::getInstance()->delete(self::RATE_TABLE, 'expires_at < ' . time());
        Db::getInstance()->delete(self::TABLE, 'sent_at < ' . (time() - 86400));
    }

    private static function selection($shopId, $orderId)
    {
        return 'id_shop = ' . (int) $shopId . ' AND id_order = ' . (int) $orderId;
    }

    private static function browserSelection(Order $order, $email, $csrf)
    {
        return self::selection($order->id_shop, $order->id)
            . ' AND browser_key = "' . self::browserKey($csrf) . '"'
            . ' AND identity_key = "' . self::identityKey($email, $csrf) . '"';
    }

    private static function browserKey($csrf)
    {
        return hash('sha256', $csrf);
    }

    private static function identityKey($email, $csrf)
    {
        return hash_hmac('sha256', strtolower(trim($email)), $csrf);
    }
}
