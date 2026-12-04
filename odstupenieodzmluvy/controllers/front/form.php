<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class OdstupenieodzmluvyFormModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    private $csrf;
    private $requestKey;
    private $isAccountForm;
    private $shopId;
    private $orderId = 0;
    private $orderNumber = '';
    private $orderDetails = '';
    private $firstName = '';
    private $lastName = '';
    private $email = '';
    private $manualItems = '';
    private $selected = [];
    private $quantities = [];
    private $order;
    private $items = [];
    private $manual = false;
    private $notice = '';
    private $receipt;
    private $guestMethod;
    private $guestOrderIds;
    private $allowUnmatched = false;
    private $itemGrant = '';

    public function init()
    {
        parent::init();
        header('Cache-Control: no-store, private, max-age=0');
        $this->shopId = (int) $this->context->shop->id;
        $this->isAccountForm = $this->context->customer->isLogged() && $this->input('manual') !== '1';
        if (!$this->isAccountForm) {
            $this->guestMethod = Odstupenieodzmluvy::guestMethod($this->shopId);
            $this->allowUnmatched = Odstupenieodzmluvy::allowsUnmatchedSubmission($this->shopId);
            $grant = $_POST['item_grant'] ?? '';
            $this->itemGrant = is_string($grant) ? $grant : '';
        }
        $this->csrf = (string) $this->context->cookie->odzw_csrf;
        if (!preg_match('/\A[0-9a-f]{64}\z/D', $this->csrf)) {
            $this->csrf = bin2hex(random_bytes(32));
            $this->context->cookie->odzw_csrf = $this->csrf;
        }

        $key = $this->input('request_key');
        $this->requestKey = preg_match('/\A[0-9a-f]{32}\z/D', $key) ? $key : bin2hex(random_bytes(16));
        $customer = $this->context->customer;
        $this->firstName = $this->input('first_name', $this->isAccountForm ? (string) $customer->firstname : '');
        $this->lastName = $this->input('last_name', $this->isAccountForm ? (string) $customer->lastname : '');
        $this->email = $this->input('email', $this->isAccountForm ? (string) $customer->email : '');
        $this->orderNumber = $this->input('order_number');
        $this->orderDetails = $this->allowUnmatched ? $this->input('order_details') : '';
        $this->orderId = $this->parseOrderId($this->isAccountForm ? $this->input('id_order') : $this->orderNumber);
        $this->manualItems = $this->input('manual_items');
        $this->manual = $this->input('manual_entry') === '1';
        $this->selected = $this->arrayInput('items');
        $this->quantities = $this->arrayInput('quantities');
    }

    public function setMedia()
    {
        parent::setMedia();
        $this->registerStylesheet('module-odzw', 'modules/odstupenieodzmluvy/views/css/form.css', ['media' => 'all']);
        $this->registerJavascript('module-odzw', 'modules/odstupenieodzmluvy/views/js/form.js', ['position' => 'bottom']);
    }

    public function postProcess()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $action = $this->input('withdrawal_action');
        $fragment = $this->input('withdrawal_fragment') === '1';
        if (!hash_equals($this->csrf, $this->input('withdrawal_token'))) {
            if ($fragment) {
                $this->sendItems([], 403);
            }
            $this->errors[] = 'Platnosť formulára vypršala. Skúste ho odoslať znova.';

            return;
        }

        $lookupActions = [
            'request_code' => 'email',
            'verify_code' => 'email',
            'verify_postcode' => 'postcode',
            'lookup_basic' => 'basic',
        ];
        if (!$this->isAccountForm && isset($lookupActions[$action])) {
            $method = $lookupActions[$action];
            if ($method !== $this->guestMethod) {
                $this->errors[] = 'Táto možnosť načítania položiek nie je dostupná. Položky môžete vyplniť ručne.';
            } elseif ($action === 'request_code') {
                $this->requestCode();
            } elseif ($action === 'verify_code') {
                $this->verifyCode();
            } else {
                $this->lookupItems($method);
            }

            return;
        }

        $this->loadItems();
        if ($fragment) {
            $this->sendItems(array_values($this->items), $this->items ? 200 : 422);
        }

        if ($action === 'submit') {
            $this->submitWithdrawal();
        }
    }

    public function initContent()
    {
        parent::initContent();

        if (!$this->receipt && !$this->items) {
            $this->loadItems();
        }

        $params = $this->input('manual') === '1' ? ['manual' => '1'] : [];
        $this->context->smarty->assign([
            'odzw_action' => $this->context->link->getModuleLink($this->module->name, 'form', $params, true),
            'odzw_manual_url' => $this->context->link->getModuleLink($this->module->name, 'form', ['manual' => '1'], true),
            'odzw_account' => $this->isAccountForm,
            'odzw_orders' => $this->isAccountForm ? WithdrawalOrders::forCustomer(
                (int) $this->context->customer->id, $this->shopId, Odstupenieodzmluvy::days($this->shopId)
            ) : [],
            'odzw_days' => Odstupenieodzmluvy::days($this->shopId),
            'odzw_order_id' => $this->orderId,
            'odzw_order_number' => $this->orderNumber,
            'odzw_order_details' => $this->orderDetails,
            'odzw_allow_unmatched' => $this->allowUnmatched,
            'odzw_first_name' => $this->firstName,
            'odzw_last_name' => $this->lastName,
            'odzw_email' => $this->email,
            'odzw_items' => $this->items,
            'odzw_selected' => $this->selected,
            'odzw_quantities' => $this->quantities,
            'odzw_manual_items' => $this->manualItems,
            'odzw_allow_manual' => !$this->isAccountForm || ($this->order && !$this->items),
            'odzw_manual' => !$this->items || $this->manual,
            'odzw_errors' => $this->errors,
            'odzw_notice' => $this->notice,
            'odzw_receipt' => $this->receipt,
            'odzw_token' => $this->csrf,
            'odzw_request_key' => $this->requestKey,
            'odzw_guest_method' => $this->guestMethod,
            'odzw_item_grant' => $this->items ? $this->itemGrant : '',
        ]);
        $this->setTemplate('module:odstupenieodzmluvy/views/templates/front/form.tpl');
    }

    private function requestCode()
    {
        $order = $this->guestOrder();
        if ($order && WithdrawalVerification::allowPublicAction($this->shopId, 'code', 20)) {
            WithdrawalVerification::request(
                $order, $this->email, WithdrawalOrders::customerEmail($order), $this->csrf, (int) $this->context->language->id
            );
        }

        $this->notice = 'Ak údaje patria k objednávke, na jej e-mail pošleme overovací kód. Môžete pokračovať aj ručným vyplnením položiek.';
    }

    private function verifyCode()
    {
        $order = $this->guestOrder();
        if (!$order || !WithdrawalVerification::verify($order, $this->email, $this->csrf, $this->input('verification_code'))) {
            $this->errors[] = 'Kód sa nepodarilo overiť. Skontrolujte údaje, vyžiadajte si nový kód alebo vyplňte položky ručne.';

            return;
        }

        $this->showGuestItems();
    }

    private function lookupItems($method)
    {
        $error = 'Položky sa nepodarilo načítať. Skontrolujte údaje, skúste inú možnosť alebo vyplňte položky ručne.';
        if (!WithdrawalVerification::allowPublicAction($this->shopId, 'lookup_items', 20)) {
            $this->errors[] = $error;

            return;
        }

        $order = $this->guestOrder();
        if (!$order || ($method === 'postcode'
            && (!WithdrawalVerification::allowPublicAction($this->shopId, 'postcode', 5, (int) $order->id)
                || !WithdrawalOrders::matchesPostcode($order, $this->input('order_postcode'))))) {
            $this->errors[] = $error;

            return;
        }

        $this->itemGrant = WithdrawalVerification::createItemGrant($order, $this->email, $this->csrf, $method);
        $this->showGuestItems();
    }

    private function showGuestItems()
    {
        $this->manual = false;
        $this->loadItems();
        if ($this->items) {
            $this->notice = 'Položky boli načítané. Vyberte položky, ktorých sa odstúpenie týka.';
        } else {
            $this->notice = 'Pre objednávku nie sú dostupné položky. Môžete ich vyplniť ručne.';
        }
    }

    private function guestOrderIds()
    {
        if ($this->guestOrderIds !== null) {
            return $this->guestOrderIds;
        }

        $this->guestOrderIds = [];
        if ($this->orderNumber === '' || Tools::strlen($this->orderNumber) > 120 || !Validate::isEmail($this->email)) {
            return $this->guestOrderIds;
        }

        $order = WithdrawalOrders::inShop($this->orderId, $this->shopId);
        $this->guestOrderIds = $order && WithdrawalOrders::matchesEmail($order, $this->email)
            ? [(int) $order->id]
            : WithdrawalOrders::matchingReferenceIds($this->orderNumber, $this->email, $this->shopId);

        return $this->guestOrderIds;
    }

    private function guestOrder()
    {
        $ids = $this->guestOrderIds();

        return count($ids) === 1 ? WithdrawalOrders::inShop($ids[0], $this->shopId) : null;
    }

    private function loadItems()
    {
        $this->order = null;
        $this->items = [];
        if ($this->isAccountForm) {
            $order = WithdrawalOrders::inShop($this->orderId, $this->shopId);
            if ($order && (int) $order->id_customer === (int) $this->context->customer->id) {
                $this->order = $order;
            }
        } else {
            $order = $this->guestOrder();
            if ($order) {
                $canLoad = $this->guestMethod === 'email'
                    ? WithdrawalVerification::isVerified($order, $this->email, $this->csrf)
                    : WithdrawalVerification::acceptsItemGrant(
                        $order, $this->email, $this->csrf, $this->itemGrant, $this->guestMethod
                    );
                if ($canLoad) {
                    $this->order = $order;
                }
            }
        }

        if ($this->order) {
            $this->items = WithdrawalOrders::items($this->order);
        }
    }

    private function submitWithdrawal()
    {
        $key = hash_hmac('sha256', $this->requestKey, $this->csrf);
        $case = WithdrawalCases::byRequest($key, $this->shopId);
        if ($case) {
            $this->setReceipt($case);

            return;
        }

        if ($this->firstName === '' || $this->lastName === '' || Tools::strlen($this->firstName) > 120
            || Tools::strlen($this->lastName) > 120 || strlen($this->email) > 254 || !Validate::isEmail($this->email)) {
            $this->errors[] = 'Vyplňte meno, priezvisko a platný e-mail na potvrdenie.';

            return;
        }

        $order = $this->order;
        if ($this->isAccountForm && !$order) {
            $this->errors[] = 'Vyberte objednávku zo svojho účtu.';

            return;
        }

        if (!$this->isAccountForm && !$this->hasGuestOrderIdentification()) {
            return;
        }

        $content = $this->withdrawalContent();
        if ($content === null) {
            return;
        }

        $orderId = $order ? (int) $order->id : null;
        if (!$this->isAccountForm) {
            if (!WithdrawalVerification::allowPublicAction($this->shopId, 'submission', 30)) {
                $this->errors[] = 'Bolo odoslaných priveľa podaní naraz. Skúste to o pár minút alebo kontaktujte obchod e-mailom.';

                return;
            }

            $matchedIds = $this->guestOrderIds();
            if (!$this->allowUnmatched && !$matchedIds) {
                $this->errors[] = 'ID ani referencia sa nezhodujú so zadaným e-mailom objednávky. Skontrolujte údaje.';

                return;
            }

            if (count($matchedIds) === 1) {
                $orderId = $matchedIds[0];
            }
        }

        $reference = $order ? '#' . (int) $order->id . ' · ' . $order->reference : $this->orderNumber;

        try {
            $case = WithdrawalCases::create([
                'id_shop' => $this->shopId,
                'id_lang' => (int) $this->context->language->id,
                'id_order' => $orderId,
                'request_key' => $key,
                'order_reference' => $reference,
                'order_details' => $this->orderDetails !== '' ? $this->orderDetails : null,
                'first_name' => $this->firstName,
                'last_name' => $this->lastName,
                'email' => $this->email,
                'content' => $content,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            $case = false;
        }
        if (!$case) {
            $this->errors[] = 'Oznámenie sa nepodarilo uložiť. Skúste to znova alebo kontaktujte obchod e-mailom.';

            return;
        }

        foreach (['customer', 'admin'] as $recipient) {
            try {
                WithdrawalMail::deliver((int) $case['id_withdrawal'], $recipient);
            } catch (Throwable $exception) {
                PrestaShopLogger::addLog('Odstúpenie od zmluvy: pokus o odoslanie e-mailu sa prerušil.', 3);
            }
        }

        $this->setReceipt(WithdrawalCases::get((int) $case['id_withdrawal']) ?: $case);
    }

    private function hasGuestOrderIdentification()
    {
        if (Tools::strlen($this->orderNumber) > 120 || Tools::strlen($this->orderDetails) > 500) {
            $this->errors[] = 'Identifikátor môže mať najviac 120 znakov a doplňujúce údaje najviac 500 znakov.';

            return false;
        }

        if ($this->orderNumber === '' && $this->orderDetails === '') {
            $this->errors[] = $this->allowUnmatched
                ? 'Uveďte ID, referenciu alebo údaje, podľa ktorých obchod objednávku nájde.'
                : 'Uveďte ID alebo referenciu objednávky.';

            return false;
        }

        return true;
    }

    private function withdrawalContent()
    {
        if ($this->items && ($this->isAccountForm || !$this->manual)) {
            $items = WithdrawalOrders::selectedItems($this->items, $this->selected, $this->quantities);
            if (!$items) {
                $this->errors[] = 'Označte aspoň jednu položku a skontrolujte množstvo.';

                return null;
            }

            return implode("\n", array_map(function ($item) {
                return $item['quantity'] . ' × ' . $item['name'];
            }, $items));
        }

        if ($this->manualItems === '' || Tools::strlen($this->manualItems) > 4000) {
            $this->errors[] = 'Uveďte položky a množstvo alebo napíšte, že odstupujete od celej objednávky.';

            return null;
        }

        return $this->manualItems;
    }

    private function setReceipt(array $case)
    {
        $this->receipt = [
            'number' => WithdrawalCases::reference($case['id_withdrawal']),
            'time' => WithdrawalCases::dateLabel($case['created_at'], $this->shopId),
            'email_accepted' => $case['customer_state'] === 'sent',
        ];
    }

    private function sendItems(array $items, $status)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['items' => $items]);
        exit;
    }

    private function parseOrderId($value)
    {
        $digits = ltrim($value, '0');

        return $digits !== '' && preg_match('/\A[0-9]{1,10}\z/D', $digits) && (float) $digits <= 4294967295
            ? (int) $digits
            : 0;
    }

    private function input($name, $default = '')
    {
        $value = Tools::getValue($name, $default);

        return is_string($value) ? trim($value) : $default;
    }

    private function arrayInput($name)
    {
        $value = Tools::getValue($name, []);

        return is_array($value) ? $value : [];
    }
}
