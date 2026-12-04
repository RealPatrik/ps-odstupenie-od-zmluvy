<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class WithdrawalOrders
{
    public static function forCustomer($customerId, $shopId, $days)
    {
        $deliveredState = (int) Configuration::get('PS_OS_DELIVERED', null, null, $shopId);
        $orders = Db::getInstance()->executeS(
            'SELECT o.id_order, o.reference, o.date_add, MAX(h.date_add) AS delivered_at
             FROM `' . _DB_PREFIX_ . 'orders` o
             LEFT JOIN `' . _DB_PREFIX_ . 'order_history` h
               ON h.id_order = o.id_order AND h.id_order_state = ' . $deliveredState . '
             WHERE o.id_customer = ' . (int) $customerId . ' AND o.id_shop = ' . (int) $shopId . '
             GROUP BY o.id_order, o.reference, o.date_add
             ORDER BY o.date_add DESC, o.id_order DESC',
            true,
            false
        ) ?: [];

        $now = new DateTimeImmutable();
        foreach ($orders as &$order) {
            // This order state is an operational estimate of receipt.
            $order['deadline_state'] = self::deadlineState($order['delivered_at'], $days, $now);
        }
        unset($order);

        return $orders;
    }

    public static function deadlineState($deliveredAt, $days, DateTimeImmutable $now)
    {
        if (!$deliveredAt || substr($deliveredAt, 0, 10) === '0000-00-00') {
            return 'unknown';
        }

        $delivered = new DateTimeImmutable($deliveredAt, $now->getTimezone());
        $lastDay = $delivered->modify('+' . (int) $days . ' days')->setTime(23, 59, 59);

        return $now > $lastDay ? 'expired' : 'active';
    }

    public static function inShop($orderId, $shopId)
    {
        if ($orderId < 1) {
            return null;
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order) || (int) $order->id_shop !== (int) $shopId) {
            return null;
        }

        return $order;
    }

    public static function matchesEmail(Order $order, $email)
    {
        $address = self::customerEmail($order);

        return $address !== '' && hash_equals(strtolower($address), strtolower(trim($email)));
    }

    public static function customerEmail(Order $order)
    {
        $customer = new Customer((int) $order->id_customer);

        return Validate::isLoadedObject($customer) ? trim($customer->email) : '';
    }

    public static function items(Order $order)
    {
        $items = [];
        foreach ($order->getProductsDetail() ?: [] as $row) {
            $items[(int) $row['id_order_detail']] = [
                'id' => (int) $row['id_order_detail'],
                'name' => $row['product_name'],
                'quantity' => (int) $row['product_quantity'],
            ];
        }

        return $items;
    }

    public static function selectedItems(array $available, array $selected, array $quantities)
    {
        $items = [];
        foreach ($selected as $id => $checked) {
            if ($checked !== '1' || !isset($available[$id]) || !isset($quantities[$id]) || !is_string($quantities[$id])) {
                return [];
            }

            $quantity = filter_var($quantities[$id], FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => $available[$id]['quantity']],
            ]);
            if ($quantity === false) {
                return [];
            }
            $item = $available[$id];
            $item['quantity'] = $quantity;
            $items[] = $item;
        }

        return $items;
    }
}
