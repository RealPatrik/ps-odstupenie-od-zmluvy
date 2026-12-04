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
    const CONFIG_GUEST_METHODS = 'ODZ_GUEST_METHODS';
    const CONFIG_GUEST_SUBMISSION = 'ODZ_GUEST_SUBMISSION';
    const GUEST_METHODS = [
        'email' => 'Jednorazový kód zaslaný e-mailom',
        'postcode' => 'PSČ z dodacej alebo fakturačnej adresy',
        'basic' => 'Bez dodatočného overenia (iba identifikátor objednávky a zhodný e-mail)',
    ];
    const GUEST_SUBMISSIONS = [
        'allow' => 'Prijať aj podanie bez zhody s objednávkou',
        'strict' => 'Vyžadovať zhodu objednávky a e-mailu',
    ];

    public function __construct()
    {
        $this->name = 'odstupenieodzmluvy';
        $this->tab = 'front_office_features';
        $this->version = '0.1.3';
        $this->author = 'Patrik Kramár';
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

    public static function guestMethod($shopId)
    {
        $stored = Configuration::get(self::CONFIG_GUEST_METHODS, null, null, $shopId);
        // v0.1.1 stored a comma-separated list. Prefer the strongest method that was selected.
        $enabled = array_intersect(array_keys(self::GUEST_METHODS), explode(',', (string) $stored));

        return reset($enabled) ?: 'email';
    }

    public static function allowsUnmatchedSubmission($shopId)
    {
        return Configuration::get(self::CONFIG_GUEST_SUBMISSION, null, null, $shopId) !== 'strict';
    }

    public function getContent()
    {
        $message = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && Tools::isSubmit('saveWithdrawalConfig')) {
            $days = filter_var(Tools::getValue(self::CONFIG_DAYS), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 3650],
            ]);
            $recipients = WithdrawalMail::parseNotificationRecipients(Tools::getValue(self::CONFIG_EMAIL, ''));
            $instructions = Tools::getValue(self::CONFIG_INSTRUCTIONS, '');
            $method = Tools::getValue(self::CONFIG_GUEST_METHODS);
            $submission = Tools::getValue(self::CONFIG_GUEST_SUBMISSION);
            if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
                $message = $this->displayError('Pre uloženie nastavení vyberte v administrácii konkrétny obchod.');
            } elseif (!is_string($method) || !isset(self::GUEST_METHODS[$method])
                || !is_string($submission) || !isset(self::GUEST_SUBMISSIONS[$submission])) {
                $message = $this->displayError('Vyberte jednu metódu načítania položiek a jedno pravidlo prijatia podania.');
            } elseif ($recipients === null) {
                $message = $this->displayError('Uveďte platné e-mailové adresy a oddeľte ich čiarkami.');
            } elseif (!$days || !is_string($instructions)
                || Tools::strlen($instructions) > 4000) {
                $message = $this->displayError('Skontrolujte lehotu (1 až 3650 dní) a dĺžku pokynov (maximálne 4000 znakov).');
            } elseif (Configuration::updateValue(self::CONFIG_DAYS, $days)
                && Configuration::updateValue(self::CONFIG_EMAIL, implode(', ', $recipients))
                && Configuration::updateValue(self::CONFIG_INSTRUCTIONS, trim($instructions))
                && Configuration::updateValue(self::CONFIG_GUEST_METHODS, $method)
                && Configuration::updateValue(self::CONFIG_GUEST_SUBMISSION, $submission)) {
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
            self::CONFIG_GUEST_METHODS => self::guestMethod($shopId),
            self::CONFIG_GUEST_SUBMISSION => self::allowsUnmatchedSubmission($shopId) ? 'allow' : 'strict',
        ];

        return $message . $helper->generateForm([['form' => [
            'legend' => ['title' => 'Nastavenia odstúpenia od zmluvy', 'icon' => 'icon-cogs'],
            'description' => 'Evidenciu podaní a stav e-mailov nájdete v menu Objednávky → Odstúpenia od zmluvy.',
            'input' => [
                ['type' => 'text', 'label' => 'Orientačná lehota v dňoch', 'name' => self::CONFIG_DAYS,
                    'required' => true, 'desc' => 'Predvolene 14 dní. Ovplyvňuje farebné označenie objednávky podľa posledného stavu Doručené. Podania po tejto lehote zostávajú dostupné.'],
                ['type' => 'text', 'label' => 'E-maily pre upozornenia e-shopu', 'name' => self::CONFIG_EMAIL,
                    'desc' => 'Viac adries oddeľte čiarkami. Ak pole necháte prázdne, upozornenia prídu na kontaktný e-mail obchodu.'],
                ['type' => 'textarea', 'label' => 'Pokyny na vrátenie tovaru', 'name' => self::CONFIG_INSTRUCTIONS,
                    'rows' => 4, 'desc' => 'Voliteľný text, napríklad adresa na vrátenie tovaru. Pridáva sa do potvrdenia zákazníkovi.'],
                ['type' => 'radio', 'label' => 'Spôsob načítania položiek pre hosťa', 'name' => self::CONFIG_GUEST_METHODS,
                    'values' => $this->radioOptions(self::CONFIG_GUEST_METHODS, self::GUEST_METHODS),
                    'desc' => 'Hosť použije vybranú metódu. Pri každej sa kontroluje zhodný e-mail objednávky.'],
                ['type' => 'radio', 'label' => 'Prijatie podania od hosťa', 'name' => self::CONFIG_GUEST_SUBMISSION,
                    'values' => $this->radioOptions(self::CONFIG_GUEST_SUBMISSION, self::GUEST_SUBMISSIONS),
                    'desc' => 'Pri povolenej nezhode hosť opíše položky ručne a objednávku môže opísať aj bez jej čísla. Pri povinnej zhode musí ID alebo referencia patriť k zadanému e-mailu.'],
            ],
            'submit' => ['title' => 'Uložiť nastavenia'],
        ]]]);
    }

    private function radioOptions($field, array $choices)
    {
        $options = [];
        foreach ($choices as $value => $label) {
            $options[] = ['id' => $field . '_' . $value, 'value' => $value, 'label' => $label];
        }

        return $options;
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
