<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class WithdrawalCases
{
    const TABLE = 'odzw_withdrawal';
    const STATUSES = [
        'received' => 'Prijaté',
        'processing' => 'Spracúva sa',
        'closed' => 'Vybavené',
    ];

    public static function install()
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            id_withdrawal INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_shop INT UNSIGNED NOT NULL,
            id_lang INT UNSIGNED NOT NULL,
            id_order INT UNSIGNED DEFAULT NULL,
            request_key CHAR(64) NOT NULL,
            order_reference VARCHAR(120) NOT NULL,
            order_details VARCHAR(500) DEFAULT NULL,
            first_name VARCHAR(120) NOT NULL,
            last_name VARCHAR(120) NOT NULL,
            email VARCHAR(254) NOT NULL,
            content MEDIUMTEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT "received",
            note TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            customer_state VARCHAR(8) NOT NULL DEFAULT "pending",
            customer_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            customer_next DATETIME DEFAULT NULL,
            customer_lease CHAR(32) DEFAULT NULL,
            admin_state VARCHAR(8) NOT NULL DEFAULT "pending",
            admin_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            admin_next DATETIME DEFAULT NULL,
            admin_lease CHAR(32) DEFAULT NULL,
            admin_sent_recipients MEDIUMTEXT NULL,
            PRIMARY KEY (id_withdrawal),
            UNIQUE KEY unique_request (request_key),
            KEY by_shop (id_shop, id_withdrawal),
            KEY customer_queue (customer_state, customer_next),
            KEY admin_queue (admin_state, admin_next)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
            && self::ensureOrderDetailsColumn()
            && self::ensureAdminSentRecipientsColumn();
    }

    public static function ensureOrderDetailsColumn()
    {
        return self::ensureColumn('order_details', 'VARCHAR(500) DEFAULT NULL AFTER order_reference');
    }

    public static function ensureAdminSentRecipientsColumn()
    {
        return self::ensureColumn('admin_sent_recipients', 'MEDIUMTEXT NULL AFTER admin_lease');
    }

    private static function ensureColumn($column, $definition)
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . self::TABLE;
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` WHERE Field = "' . $column . '"', true, false);
        if ($columns === false) {
            return false;
        }

        return $columns || $db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    }

    public static function create(array $data)
    {
        $escaped = [];
        foreach ($data as $field => $value) {
            $escaped[$field] = is_string($value) ? pSQL($value, true) : $value;
        }

        // A duplicate POST retrieves the original case and retains its original timestamp.
        Db::getInstance()->insert(self::TABLE, $escaped, true, false, Db::INSERT_IGNORE);

        return self::byRequest($data['request_key'], $data['id_shop']);
    }

    public static function byRequest($key, $shopId)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE request_key = "' . pSQL($key) . '" AND id_shop = ' . (int) $shopId,
            false
        );
    }

    public static function get($id)
    {
        return Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id_withdrawal = ' . (int) $id,
            false
        );
    }

    public static function reference($id)
    {
        return 'ODZ-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public static function dateLabel($utc, $shopId)
    {
        $zone = Configuration::get('PS_TIMEZONE', null, null, $shopId) ?: 'Europe/Bratislava';
        try {
            $timezone = new DateTimeZone($zone);
        } catch (Exception $exception) {
            $timezone = new DateTimeZone('Europe/Bratislava');
        }

        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone($timezone)->format('d.m.Y H:i:s T');
    }
}
