<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'odstupenieodzmluvy/odstupenieodzmluvy.php';

class AdminOdstupenieodzmluvyController extends ModuleAdminController
{
    const PAGE_SIZE = 30;

    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
        $this->meta_title = 'Odstúpenia od zmluvy';
    }

    public function postProcess()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Tools::isSubmit('odzw_action')) {
            return;
        }

        if (!$this->access('edit') || !$this->checkToken()) {
            $this->errors[] = 'Na úpravu podaní nemáte oprávnenie.';

            return;
        }

        $case = $this->getVisibleCase((int) Tools::getValue('case_id'));
        if (!$case) {
            $this->errors[] = 'Podanie sa nenašlo.';

            return;
        }

        $action = $this->value('odzw_action');
        if ($action === 'save') {
            $status = $this->value('status');
            $note = $this->value('note');
            if (!isset(WithdrawalCases::STATUSES[$status]) || Tools::strlen($note) > 4000) {
                $this->errors[] = 'Skontrolujte stav a dĺžku internej poznámky.';

                return;
            }

            $saved = Db::getInstance()->update(WithdrawalCases::TABLE, [
                'status' => pSQL($status),
                'note' => pSQL($note, true),
            ], 'id_withdrawal = ' . (int) $case['id_withdrawal'], 1);
            if (!$saved) {
                $this->errors[] = 'Zmeny sa nepodarilo uložiť.';

                return;
            }
        } elseif (in_array($action, ['customer', 'admin'], true)) {
            WithdrawalMail::retry((int) $case['id_withdrawal'], $action);
        } else {
            return;
        }

        Tools::redirectAdmin($this->baseUrl() . '&case_id=' . (int) $case['id_withdrawal']);
    }

    public function renderList()
    {
        $caseId = (int) Tools::getValue('case_id');
        if ($caseId) {
            return $this->renderCase($caseId);
        }

        $query = Tools::substr($this->value('reference'), 0, 120);
        $where = $this->shopFilter();
        if ($query !== '') {
            $where .= ' AND (LOCATE("' . pSQL($query, true) . '", order_reference) > 0';
            if (preg_match('/\A(?:ODZ-)?([0-9]{1,10})\z/iD', $query, $number)) {
                $where .= ' OR id_withdrawal = ' . (int) $number[1] . ' OR id_order = ' . (int) $number[1];
            }
            $where .= ')';
        }

        $db = Db::getInstance();
        $table = _DB_PREFIX_ . WithdrawalCases::TABLE;
        $total = (int) $db->getValue('SELECT COUNT(*) FROM `' . $table . '` WHERE ' . $where);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = max(1, min($pages, (int) Tools::getValue('page_number', 1)));
        $rows = $db->executeS('SELECT * FROM `' . $table . '` WHERE ' . $where
            . ' ORDER BY id_withdrawal DESC LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE)) ?: [];
        foreach ($rows as &$row) {
            $row = $this->present($row);
        }
        unset($row);

        $url = $this->baseUrl();
        $filterUrl = $url . '&reference=' . rawurlencode($query);
        $this->context->smarty->assign([
            'odzw_rows' => $rows,
            'odzw_filter' => $query,
            'odzw_token' => $this->token,
            'odzw_url' => $url,
            'odzw_page' => $page,
            'odzw_pages' => $pages,
            'odzw_previous' => $filterUrl . '&page_number=' . ($page - 1),
            'odzw_next' => $filterUrl . '&page_number=' . ($page + 1),
            'odzw_settings_url' => $this->context->link->getAdminLink('AdminModules') . '&configure=odstupenieodzmluvy',
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'odstupenieodzmluvy/views/templates/admin/list.tpl');
    }

    private function renderCase($id)
    {
        $case = $this->getVisibleCase($id);
        if (!$case) {
            $this->errors[] = 'Podanie sa nenašlo alebo k nemu nemáte prístup.';

            return '';
        }

        $this->context->smarty->assign([
            'odzw_case' => $this->present($case),
            'odzw_url' => $this->baseUrl(),
            'odzw_order_url' => $case['id_order'] ? $this->context->link->getAdminLink(
                'AdminOrders', true, [], ['id_order' => (int) $case['id_order'], 'vieworder' => 1]
            ) : '',
            'odzw_statuses' => WithdrawalCases::STATUSES,
            'odzw_can_edit' => $this->access('edit'),
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'odstupenieodzmluvy/views/templates/admin/detail.tpl');
    }

    private function getVisibleCase($id)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . WithdrawalCases::TABLE . '`
             WHERE id_withdrawal = ' . (int) $id . ' AND ' . $this->shopFilter(),
            false
        );
    }

    private function shopFilter()
    {
        $shops = array_map('intval', Shop::getContextListShopID());

        return 'id_shop IN (' . implode(',', $shops ?: [0]) . ')';
    }

    private function present(array $case)
    {
        $mailLabels = ['pending' => 'Čaká na odoslanie', 'sent' => 'Prijaté poštou', 'failed' => 'Chyba odoslania'];
        $case['number'] = WithdrawalCases::reference($case['id_withdrawal']);
        $case['time'] = WithdrawalCases::dateLabel($case['created_at'], (int) $case['id_shop']);
        $case['status_label'] = WithdrawalCases::STATUSES[$case['status']];
        $case['customer_label'] = $mailLabels[$case['customer_state']];
        $case['admin_label'] = $mailLabels[$case['admin_state']];
        $case['url'] = $this->baseUrl() . '&case_id=' . (int) $case['id_withdrawal'];

        return $case;
    }

    private function baseUrl()
    {
        return $this->context->link->getAdminLink('AdminOdstupenieodzmluvy');
    }

    private function value($key)
    {
        $value = Tools::getValue($key, '');

        return is_string($value) ? trim($value) : '';
    }
}
