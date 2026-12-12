<?php
/**
 * Free GA4 PrestaShop Module
 *
 * For support feel free to contact us on our website at https://www.tecnoacquisti.com
 *
 * @author    Tecnoacquisti.com <helpdesk@tecnoacquisti.com>
 * @copyright 2009-2026 Tecnoacquisti.com
 * @license   https://opensource.org/licenses/MIT MIT License
 *
 * @version   1.1.2
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Freega4 extends Module
{
    protected $config_form = false;

    public function __construct()
    {
        $this->name = 'freega4';
        $this->tab = 'analytics_stats';
        $this->version = '1.1.2';
        $this->author = 'Tecnoacquisti.com';
        $this->need_instance = 0;

        /*
         * Set $this->bootstrap to true if your module is compliant with bootstrap (PrestaShop 1.6)
         */
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Free GA4 Integration');
        $this->description = $this->l('Free GA4 (Google Analytics 4) integration module in prestashop');

        $this->ps_versions_compliancy = ['min' => '1.6', 'max' => _PS_VERSION_];
    }

    /**
     * Don't forget to create update methods if needed:
     * http://doc.prestashop.com/display/PS16/Enabling+the+Auto-Update
     */
    public function install()
    {
        Configuration::updateValue('FREEGA4_LIVE_MODE', false);

        return parent::install()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayFooterProduct')
            && $this->registerHook('displayFooter')
            && $this->registerHook('orderConfirmation')
            && Configuration::updateValue('FREEGA4_GTAG_ID', '')
            && Configuration::updateValue('FREEGA4_ACTIVE', 0)
            && Configuration::updateValue('FREEGA4_ECOMMERCE', 0);
    }

    public function uninstall()
    {
        Configuration::deleteByName('FREEGA4_LIVE_MODE');
        Configuration::deleteByName('FREEGA4_ACTIVE');
        Configuration::deleteByName('FREEGA4_GTAG_ID');
        Configuration::deleteByName('FREEGA4_ECOMMERCE');
        Configuration::deleteByName('FREEGA4_VANILLAJS');
        Configuration::deleteByName('FREEGA4_CONSENT_MANAGER');
        Configuration::deleteByName('FREEGA4_LG_PURPOSE');

        return parent::uninstall();
    }

    /**
     * Load the configuration form
     */
    public function getContent()
    {
        $output = '';
        $useSsl = (bool) Configuration::get('PS_SSL_ENABLED_EVERYWHERE') || (bool) Configuration::get('PS_SSL_ENABLED');
        $shop_base_url = $this->context->link->getBaseLink((int) $this->context->shop->id, $useSsl);

        /*
         * If values have been submitted in the form, process.
         */
        if (((bool) Tools::isSubmit('submitFreega4Module')) == true) {
            $output .= $this->postProcess();
        }

        $this->context->smarty->assign('module_dir', $this->_path);
        $this->context->smarty->assign([
            'shop_base_url' => $shop_base_url,
        ]);

        $output .= $this->context->smarty->fetch($this->local_path . 'views/templates/admin/configure.tpl');
        $output .= $this->renderForm();
        $output .= $this->context->smarty->fetch($this->local_path . 'views/templates/admin/consent_mode_notice.tpl');
        $output .= $this->context->smarty->fetch($this->local_path . 'views/templates/admin/copyright.tpl');

        return $output;
    }

    /**
     * Create the form that will be displayed in the configuration of your module.
     */
    protected function renderForm()
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitFreega4Module';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFormValues(), /* Add values for your inputs */
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$this->getConfigForm()]);
    }

    /**
     * Create the structure of your form.
     */
    protected function getConfigForm()
    {
        return [
            'form' => [
                'legend' => [
                    'title' => $this->l('Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Active'),
                        'name' => 'FREEGA4_ACTIVE',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Ecommerce tracking'),
                        'name' => 'FREEGA4_ECOMMERCE',
                        'desc' => $this->l('Requires PrestaShop > 1.7.6.X'),
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'active_off',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'col' => 3,
                        'type' => 'text',
                        'desc' => $this->l('Enter the GA4 Measurement ID, for example G-XXXXXXXXXX.'),
                        'name' => 'FREEGA4_GTAG_ID',
                        'label' => $this->l('GA4 ID'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];
    }

    /**
     * Set values for the inputs.
     */
    protected function getConfigFormValues()
    {
        return [
            'FREEGA4_ACTIVE' => Tools::getValue('FREEGA4_ACTIVE', Configuration::get('FREEGA4_ACTIVE')),
            'FREEGA4_GTAG_ID' => Tools::getValue('FREEGA4_GTAG_ID', Configuration::get('FREEGA4_GTAG_ID')),
            'FREEGA4_ECOMMERCE' => Tools::getValue('FREEGA4_ECOMMERCE', Configuration::get('FREEGA4_ECOMMERCE')),
        ];
    }

    /**
     * Save form data.
     */
    protected function postProcess()
    {
        $output = '';
        $this->_errors = [];
        $form_values = $this->getConfigFormValues();

        foreach (array_keys($form_values) as $key) {
            if ($key === 'FREEGA4_GTAG_ID') {
                $measurementId = strtoupper(trim((string) Tools::getValue($key)));

                if ($measurementId !== '' && !preg_match('/^G-[A-Z0-9]{4,32}$/', $measurementId)) {
                    $this->_errors[] = $this->l('GA4 ID format is invalid.');

                    continue;
                }

                Configuration::updateValue($key, pSQL($measurementId));
            } else {
                Configuration::updateValue($key, (int) Tools::getValue($key));
            }
        }

        // If we collected any errors, build and return them immediately
        if (!empty($this->_errors)) {
            $errors_message = '';
            foreach ($this->_errors as $error) {
                if (!empty($errors_message)) {
                    $errors_message .= "\n";
                }
                $errors_message .= $error . ' ' . $this->l('Settings failed');
            }

            return $this->displayError($errors_message);
        }

        // No errors: display confirmation
        $output .= $this->displayConfirmation($this->l('Settings updated'));

        return $output;
    }

    /**
     * Return the active measurement ID for the consent manager.
     */
    public function consentMeasurementId()
    {
        $id = (string) Configuration::get('FREEGA4_GTAG_ID');

        return $this->active && Configuration::get('FREEGA4_ACTIVE') && preg_match('/^G-[A-Z0-9]{4,32}$/D', $id) ? $id : '';
    }

    private function usesBasicConsent()
    {
        $consent = Module::getInstanceByName('artcokiechoicespro');

        return $consent && method_exists($consent, 'usesBasicConsent') && $consent->usesBasicConsent();
    }

    public function hookDisplayHeader()
    {
        $id = $this->consentMeasurementId();
        if ($id === '') {
            return '';
        }

        if ($this->usesBasicConsent()) {
            return '';
        }

        $this->smarty->assign(['gtag_id' => $id]);

        return $this->display(__FILE__, 'gtag.tpl');
    }

    public function hookDisplayFooterProduct()
    {
        $ecommerce = (int) Configuration::get('FREEGA4_ECOMMERCE');

        if ($ecommerce === 1 && $this->consentMeasurementId() !== '') {
            $this->smarty->assign('freega4_basic', $this->usesBasicConsent());
            $id_product = (int) Tools::getValue('id_product');
            $lang_id = (int) Configuration::get('PS_LANG_DEFAULT');
            $product = new Product($id_product, false, $lang_id);
            $attribute_id = (int) Tools::getValue('id_product_attribute');
            $product_sku = $id_product . 'v' . $attribute_id;
            $product_category = $product->category;
            if ($product_category == '') {
                $product_category = $this->l('Not detected');
            }
            $id_manufacturer = $product->id_manufacturer;
            $manufacturer_name = Manufacturer::getNameById((int) $id_manufacturer);

            $this->smarty->assign([
                'product_sku' => $product_sku,
                'product_name' => $product->name,
                'product_category' => $product_category,
                'manufacturer_name' => $manufacturer_name,
            ]);

            return $this->display(__FILE__, 'productview.tpl');
        }
    }

    public function hookOrderConfirmation($params)
    {
        $ecommerce = (int) Configuration::get('FREEGA4_ECOMMERCE');

        if ($ecommerce === 1 && $this->consentMeasurementId() !== '') {
            $this->smarty->assign('freega4_basic', $this->usesBasicConsent());
            $order = $params['order'];
            $order_id = $order->reference;
            $total_paid = $order->total_paid;
            $total_paid_tax_excl = $order->total_paid_tax_excl;
            $total_tax = $total_paid - $total_paid_tax_excl;
            $total_shipping = $order->total_shipping;
            $total_discounts = (float) $order->total_discounts;
            $discounts = '';
            if ($total_discounts > 0) {
                $sql = 'SELECT `name` FROM `' . _DB_PREFIX_ . 'order_cart_rule` WHERE `id_order` = ' . (int) $order->id . ';';
                if ($results = Db::getInstance()->ExecuteS($sql)) {
                    foreach ($results as $row) {
                        $name = $row['name'];
                        $discounts = $discounts . '#' . $name;
                    }
                }
            }

            $order_list_details = [];
            $ord_details = $order->getOrderDetailList();
            foreach ($ord_details as $detail) {
                $product_id = $detail['product_id'];
                $product_attribute_id = $detail['product_attribute_id'];
                $product_sku = $product_id . 'v' . $product_attribute_id;
                $lang_id = (int) Configuration::get('PS_LANG_DEFAULT');
                $product = new Product($product_id, false, $lang_id);
                $product_name = $product->name;
                $product_category = $product->category;
                $id_manufacturer = $product->id_manufacturer;
                $manufacturer_name = Manufacturer::getNameById((int) $id_manufacturer);
                if ($product_category == '') {
                    $product_category = $this->l('Not detected');
                }
                $product_price = $detail['product_price'];
                $product_quantity = $detail['product_quantity'];
                $order_list_details[] = [
                    'product_sku' => $product_sku,
                    'product_name' => $product_name,
                    'product_category' => $product_category,
                    'product_manufacturer' => $manufacturer_name,
                    'product_price' => (float) $product_price,
                    'product_quantity' => $product_quantity,
                ];
            }
            $this->smarty->assign([
                'ecommerce' => $ecommerce,
                'order_id' => $order_id,
                'total_paid' => (float) $total_paid,
                'total_paid_tax_excl' => (float) $total_paid_tax_excl,
                'total_tax' => (float) $total_tax,
                'total_shipping' => (float) $total_shipping,
                'discounts' => $discounts,
                'ord_details' => $order_list_details,
            ]);

            return $this->display(__FILE__, 'orderconfirmation.tpl');
        }
    }

    public function hookDisplayFooter()
    {
        $ecommerce = (int) Configuration::get('FREEGA4_ECOMMERCE');

        if ($ecommerce === 1 && $this->consentMeasurementId() !== '') {
            $this->smarty->assign('freega4_basic', $this->usesBasicConsent());
            return $this->display(__FILE__, 'ga4_jscart_vanilla.tpl');
        }
    }
}
