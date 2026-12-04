<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/WithdrawalOrders.php';
require_once __DIR__ . '/classes/WithdrawalCases.php';
require_once __DIR__ . '/classes/WithdrawalMail.php';
require_once __DIR__ . '/classes/WithdrawalVerification.php';

class Odstupenieodzmluvy extends Module
{
    const CONFIG_DAYS = 'ODZ_WITHDRAWAL_DAYS';
    const CONFIG_EMAIL = 'ODZ_NOTIFICATION_EMAIL';
    const CONFIG_INSTRUCTIONS = 'ODZ_RETURN_INSTRUCTIONS';

    public function __construct()
    {
        $this->name = 'odstupenieodzmluvy';
        $this->tab = 'front_office_features';
        $this->version = '0.1.0';
        $this->author = 'Odstúpenie od zmluvy';
        $this->bootstrap = true;
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.8.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = 'Odstúpenie od zmluvy';
        $this->description = 'Prijatie a evidencia oznámení o odstúpení od zmluvy.';
        $this->tabs = [[
            'class_name' => 'AdminOdstupenieodzmluvy',
            'parent_class_name' => 'AdminParentOrders',
            'name' => 'Odstúpenia od zmluvy',
            'visible' => true,
        ]];
    }

    public function install()
    {
        if (!WithdrawalCases::install() || !WithdrawalVerification::install() || !parent::install()) {
            return false;
        }

        foreach (['displayFooter', 'displayCustomerAccount', 'displayOrderDetail'] as $hook) {
            if (!$this->registerHook($hook)) {
                parent::uninstall();

                return false;
            }
        }

        return true;
    }

    public static function days($shopId)
    {
        return (int) Configuration::get(self::CONFIG_DAYS, null, null, $shopId) ?: 14;
    }

    public function getContent()
    {
        $message = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && Tools::isSubmit('saveWithdrawalConfig')) {
            $days = filter_var(Tools::getValue(self::CONFIG_DAYS), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 3650],
            ]);
            $email = Tools::getValue(self::CONFIG_EMAIL, '');
            $instructions = Tools::getValue(self::CONFIG_INSTRUCTIONS, '');
            if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
                $message = $this->displayError('Pre uloženie nastavení vyberte v administrácii konkrétny obchod.');
            } elseif (!$days || !is_string($email) || !is_string($instructions)
                || (trim($email) !== '' && !Validate::isEmail(trim($email)))
                || Tools::strlen($instructions) > 4000) {
                $message = $this->displayError('Skontrolujte lehotu (1 až 3650 dní), e-mail a dĺžku pokynov (maximálne 4000 znakov).');
            } elseif (Configuration::updateValue(self::CONFIG_DAYS, $days)
                && Configuration::updateValue(self::CONFIG_EMAIL, trim($email))
                && Configuration::updateValue(self::CONFIG_INSTRUCTIONS, trim($instructions))) {
                $message = $this->displayConfirmation('Nastavenia boli uložené.');
            } else {
                $message = $this->displayError('Nastavenia sa nepodarilo uložiť.');
            }
        }

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->show_toolbar = false;
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->submit_action = 'saveWithdrawalConfig';
        $shopId = (int) $this->context->shop->id;
        $helper->fields_value = [
            self::CONFIG_DAYS => self::days($shopId),
            self::CONFIG_EMAIL => Configuration::get(self::CONFIG_EMAIL),
            self::CONFIG_INSTRUCTIONS => Configuration::get(self::CONFIG_INSTRUCTIONS),
        ];

        return $message . $helper->generateForm([['form' => [
            'legend' => ['title' => 'Nastavenia odstúpenia od zmluvy', 'icon' => 'icon-cogs'],
            'description' => 'Evidenciu podaní a stav e-mailov nájdete v menu Objednávky → Odstúpenia od zmluvy.',
            'input' => [
                ['type' => 'text', 'label' => 'Orientačná lehota v dňoch', 'name' => self::CONFIG_DAYS,
                    'required' => true, 'desc' => 'Predvolene 14 dní. Ovplyvňuje farebné označenie objednávky podľa posledného stavu Doručené. Podania po tejto lehote zostávajú dostupné.'],
                ['type' => 'text', 'label' => 'E-mail pre upozornenia e-shopu', 'name' => self::CONFIG_EMAIL,
                    'desc' => 'Prázdne pole použije kontaktný e-mail obchodu. Odosielateľ sa riadi nastaveniami pošty PrestaShopu.'],
                ['type' => 'textarea', 'label' => 'Pokyny na vrátenie tovaru', 'name' => self::CONFIG_INSTRUCTIONS,
                    'rows' => 4, 'desc' => 'Voliteľný text, napríklad adresa na vrátenie tovaru. Pridáva sa do potvrdenia zákazníkovi.'],
            ],
            'submit' => ['title' => 'Uložiť nastavenia'],
        ]]]);
    }

    public function hookDisplayFooter()
    {
        return $this->renderEntry('footer');
    }

    public function hookDisplayCustomerAccount()
    {
        return $this->renderEntry('account');
    }

    public function hookDisplayOrderDetail($params)
    {
        $order = isset($params['order']) ? $params['order'] : null;
        if (!$order instanceof Order || !$this->context->customer->isLogged()
            || (int) $order->id_customer !== (int) $this->context->customer->id) {
            return '';
        }

        return $this->renderEntry('order', ['id_order' => (int) $order->id]);
    }

    private function renderEntry($placement, array $params = [])
    {
        $this->context->smarty->assign([
            'odzw_link' => $this->context->link->getModuleLink($this->name, 'form', $params, true),
            'odzw_placement' => $placement,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/link.tpl');
    }
}
