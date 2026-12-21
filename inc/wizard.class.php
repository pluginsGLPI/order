<?php

/**
 * -------------------------------------------------------------------------
 * Order plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Order.
 *
 * Order is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Order is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Order. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2009-2023 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

use Glpi\DBAL\QueryExpression;

/**
 * Wizards creating an order with its lines, a product reference with its suppliers, and a bill
 * with its billed items (front/wizard.form.php, templates/wizard_*.html.twig,
 * public/js/order_wizard.js). Nothing is written before the last step; every value is checked
 * again on the creation, the steps of the browser only guide the user.
 */
class PluginOrderWizard
{
    public const TYPES = ['order', 'reference', 'bill'];

    /** Step of the first error found on the creation, to reopen the wizard on it */
    public int $error_step = 0;

    /** @var list<string> errors found on the creation */
    public array $errors = [];


    public static function getWizardURL(string $type, array $params = []): string
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/order/front/wizard.form.php?'
            . Toolbox::append_params(['type' => $type] + $params);
    }


    public static function getAjaxURL(): string
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/order/ajax/wizard.php';
    }


    /**
     * Whether the user may use the wizard of the given type
     */
    public static function canUse(string $type): bool
    {
        return match ($type) {
            'order'     => PluginOrderOrder::canCreate(),
            'reference' => PluginOrderReference::canCreate(),
            'bill'      => PluginOrderBill::canCreate(),
            default     => false,
        };
    }


    private function addError(int $step, string $message): void
    {
        if ($this->errors === []) {
            $this->error_step = $step;
        }

        $this->errors[] = $message;
    }


    /**
     * Separators of the numbers of the user, for the totals computed by the browser
     *
     * @return array{decimals: string, thousands: string}
     */
    private function getNumberFormat(): array
    {
        return match ((int) ($_SESSION['glpinumber_format'] ?? 0)) {
            1       => ['decimals' => '.', 'thousands' => ','],
            2       => ['decimals' => ',', 'thousands' => ' '],
            3       => ['decimals' => '.', 'thousands' => ''],
            4       => ['decimals' => ',', 'thousands' => ''],
            default => ['decimals' => '.', 'thousands' => ' '],
        };
    }


    /**
     * Common context of the wizards
     *
     * @return array<string, mixed>
     */
    private function getCommonContext(string $type, int $step): array
    {
        return [
            'type'           => $type,
            'form_url'       => self::getWizardURL($type),
            'ajax_url'       => self::getAjaxURL(),
            'cancel_url'     => PluginOrderMenu::getSearchURL(),
            'step'           => $step,
            'number_format'  => $this->getNumberFormat(),
            'number_step'    => PLUGIN_ORDER_NUMBER_STEP,
            'multi_entities' => Session::isMultiEntitiesMode(),
            'active_entity'  => (int) $_SESSION['glpiactive_entity'],
        ];
    }


    /**
     * Rows of a table restricted to the visible entities when it has entities, by name
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param array<mixed> $where
     * @return list<array{id: int, name: string}>
     */
    private static function getOptions(string $itemtype, array $where = [], int|array|string $entities = ''): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $item  = getItemForItemtype($itemtype);
        $table = $itemtype::getTable();
        if ($item === false || !$DB->tableExists($table)) {
            return [];
        }

        if ($item->isEntityAssign()) {
            $where += getEntitiesRestrictCriteria($table, '', $entities, $item->maybeRecursive());
        }

        if ($item->maybeDeleted()) {
            $where[$table . '.is_deleted'] = 0;
        }

        if ($item->maybeTemplate()) {
            $where[$table . '.is_template'] = 0;
        }

        $options = [];
        foreach ($DB->request(['FROM' => $table, 'WHERE' => $where, 'ORDER' => $table . '.name']) as $row) {
            $options[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        return $options;
    }


    // ---------------------------------------------------------------- Order

    /**
     * Values of a new order: those of the chosen template, or the defaults of the order form
     *
     * @return array<string, mixed>
     */
    public static function getOrderDefaults(int $templates_id = 0): array
    {
        $config = PluginOrderConfig::getConfig();
        $order  = new PluginOrderOrder();
        $order->getEmpty();

        $from_template = $templates_id > 0
            && $order->getFromDB($templates_id)
            && $order->fields['is_template']
            && $order->can($templates_id, READ);
        if (!$from_template) {
            $order->getEmpty();
        }

        $fields   = $order->fields;
        $entity   = (int) $_SESSION['glpiactive_entity'];
        $taxes_id = (int) $config->getDefaultTaxes();

        return [
            'templates_id'                      => $from_template ? $templates_id : 0,
            'entities_id'                       => $entity,
            'is_recursive'                      => (int) ($fields['is_recursive'] ?? 0),
            'name'                              => autoName((string) ($fields['name'] ?? ''), 'name', $from_template, PluginOrderOrder::class, $entity),
            'num_order'                         => autoName((string) ($fields['num_order'] ?? ''), 'num_order', $from_template, PluginOrderOrder::class, $entity),
            'order_date'                        => date('Y-m-d'),
            'duedate'                           => (string) ($fields['duedate'] ?? ''),
            'plugin_order_ordertypes_id'        => (int) ($fields['plugin_order_ordertypes_id'] ?? 0),
            'budgets_id'                        => (int) ($fields['budgets_id'] ?? 0),
            'locations_id'                      => (int) ($fields['locations_id'] ?? 0),
            'plugin_order_orderpayments_id'     => (int) ($fields['plugin_order_orderpayments_id'] ?? 0),
            'ecotax_price'                      => (float) ($fields['ecotax_price'] ?? 0),
            'port_price'                        => (float) ($fields['port_price'] ?? 0),
            'plugin_order_ordertaxes_ecotax_id' => $from_template ? (int) $fields['plugin_order_ordertaxes_ecotax_id'] : $taxes_id,
            'plugin_order_ordertaxes_id'        => $from_template ? (int) $fields['plugin_order_ordertaxes_id'] : $taxes_id,
            'suppliers_id'                      => (int) ($fields['suppliers_id'] ?? 0),
            'contacts_id'                       => (int) ($fields['contacts_id'] ?? 0),
            'is_helpdesk_visible'               => (int) ($fields['is_helpdesk_visible'] ?? 1),
            'global_discount'                   => (float) ($fields['global_discount'] ?? 0),
            'plugin_order_accountsections_id'   => (int) ($fields['plugin_order_accountsections_id'] ?? 0),
            'comment'                           => (string) ($fields['comment'] ?? ''),
            'users_id'                          => (int) Session::getLoginUserID(),
            'groups_id'                         => (int) ($fields['groups_id'] ?: $config->getDefaultAuthorGroup()),
            'users_id_delivery'                 => (int) ($fields['users_id_delivery'] ?: $config->getDefaultRecipient()),
            'groups_id_delivery'                => (int) ($fields['groups_id_delivery'] ?: $config->getDefaultRecipientGroup()),
        ];
    }


    /**
     * Lines of a template, grouped as they were added
     *
     * @return list<array<string, mixed>>
     */
    public static function getTemplateLines(int $templates_id): array
    {
        /** @var DBmysql $DB */
        global $DB;

        if ($templates_id <= 0) {
            return [];
        }

        $lines = [];
        foreach (
            $DB->request([
                'SELECT'  => [
                    'plugin_order_references_id', 'itemtype', 'price_taxfree', 'discount',
                    'plugin_order_ordertaxes_id', 'plugin_order_analyticnatures_id',
                    'COUNT' => 'id AS quantity',
                ],
                'FROM'    => PluginOrderOrder_Item::getTable(),
                'WHERE'   => [
                    'plugin_order_orders_id' => $templates_id,
                    // A free reference belongs to its order: it is not taken again
                    'NOT'                    => ['itemtype' => PluginOrderReferenceFree::class],
                ],
                'GROUPBY' => [
                    'plugin_order_references_id', 'itemtype', 'price_taxfree', 'discount',
                    'plugin_order_ordertaxes_id', 'plugin_order_analyticnatures_id',
                ],
            ]) as $row
        ) {
            $lines[] = [
                'reference_id' => (int) $row['plugin_order_references_id'],
                'itemtype'     => (string) $row['itemtype'],
                'name'         => Dropdown::getDropdownName(PluginOrderReference::getTable(), (int) $row['plugin_order_references_id']),
                'quantity'     => (int) $row['quantity'],
                'price'        => (float) $row['price_taxfree'],
                'discount'     => (float) $row['discount'],
                'taxes_id'     => (int) $row['plugin_order_ordertaxes_id'],
                'analytic_id'  => (int) $row['plugin_order_analyticnatures_id'],
            ];
        }

        return $lines;
    }


    /**
     * Context of templates/wizard_order.html.twig
     *
     * @param array<string, mixed>|null $values posted values, shown again after an error
     * @param list<array<string, mixed>>|null $lines posted lines
     * @return array<string, mixed>
     */
    public function getOrderContext(int $templates_id = 0, ?array $values = null, ?array $lines = null): array
    {
        $config = PluginOrderConfig::getConfig();

        $defaults = self::getOrderDefaults($values !== null ? (int) ($values['templates_id'] ?? 0) : $templates_id);
        $values   = $values !== null ? array_intersect_key($values, $defaults) + $defaults : $defaults;
        $lines  ??= self::getTemplateLines((int) $values['templates_id']);

        $taxes = [];
        foreach (self::getOptions(PluginOrderOrderTax::class) as $tax) {
            $taxes[] = $tax + ['rate' => (float) $tax['name']];
        }

        $budget_condition = [];
        if ($config->canHideInactiveBudgets()) {
            $budget_condition = [
                'OR' => [
                    ['end_date' => null],
                    ['end_date' => ['>', date('Y-m-d')]],
                ],
            ];
        }

        return $this->getCommonContext('order', $this->error_step) + [
            'is_configured'       => $config->isConfigured(),
            'config_url'          => $config->getLinkURL(),
            'templates'           => PluginOrderOrder::getTemplateChoices(),
            'template_url'        => self::getWizardURL('order') . '&templates_id=',
            'values'              => $values,
            'lines'               => $lines,
            'taxes'               => $taxes,
            'default_tax'         => (int) $config->getDefaultTaxes(),
            'analytic_displayed'  => (bool) $config->isAnalyticNatureDisplayed(),
            'analytic_mandatory'  => (bool) $config->isAnalyticNatureMandatory(),
            'analytics'           => $config->isAnalyticNatureDisplayed() ? self::getOptions(PluginOrderAnalyticnature::class) : [],
            'account_displayed'   => (bool) $config->isAccountSectionDisplayed(),
            'account_mandatory'   => (bool) $config->isAccountSectionMandatory(),
            'use_free'            => (bool) $config->useFreeReference(),
            'use_validation'      => (bool) $config->useValidation(),
            'budget_condition'    => $budget_condition,
        ];
    }


    /**
     * Data of a supplier for the order wizard: its contacts, the references it sells in the
     * entity of the order, and a summary (references, quality, orders in progress)
     *
     * @return array<string, mixed>|null null when the supplier may not be viewed
     */
    public static function getSupplierData(int $suppliers_id, int $entities_id): ?array
    {
        /** @var DBmysql $DB */
        global $DB;

        $supplier = new Supplier();
        if ($suppliers_id <= 0 || !$supplier->can($suppliers_id, READ)) {
            return null;
        }

        $contacts = [];
        foreach (
            $DB->request([
                'SELECT'     => ['c.id', 'c.name', 'c.firstname'],
                'FROM'       => Contact::getTable() . ' AS c',
                'INNER JOIN' => [
                    Contact_Supplier::getTable() . ' AS s' => ['ON' => ['s' => 'contacts_id', 'c' => 'id']],
                ],
                'WHERE'      => ['s.suppliers_id' => $suppliers_id, 'c.is_deleted' => 0],
                'ORDER'      => ['c.name', 'c.firstname'],
            ]) as $row
        ) {
            $contacts[] = ['id' => (int) $row['id'], 'name' => formatUserName(0, '', $row['name'], $row['firstname'])];
        }

        $references = [];
        foreach (self::getSupplierReferences($suppliers_id, $entities_id) as $row) {
            $item         = getItemForItemtype((string) $row['itemtype']);
            $references[] = [
                'id'        => (int) $row['id'],
                'itemtype'  => (string) $row['itemtype'],
                'type_name' => $item !== false ? $item::getTypeName(1) : (string) $row['itemtype'],
                'name'      => (string) $row['name'],
                'code'      => (string) $row['reference_code'],
                'price'     => (float) $row['price_taxfree'],
            ];
        }

        $config  = PluginOrderConfig::getConfig();
        $quality = null;
        if ($config->canUseSupplierSatisfaction()) {
            $mark = $DB->request([
                'SELECT'     => [
                    new QueryExpression(
                        'AVG((' . implode(' + ', array_map(
                            static fn(string $field): string => DBmysql::quoteName('survey.' . $field),
                            PluginOrderSurveySupplier::QUESTIONS,
                        )) . ') / ' . count(PluginOrderSurveySupplier::QUESTIONS) . ') AS ' . DBmysql::quoteName('note'),
                    ),
                    'COUNT' => 'survey.id AS nb',
                ],
                'FROM'       => PluginOrderSurveySupplier::getTable() . ' AS survey',
                'INNER JOIN' => [
                    PluginOrderOrder::getTable() . ' AS orders' => [
                        'ON' => ['survey' => 'plugin_order_orders_id', 'orders' => 'id'],
                    ],
                ],
                'WHERE'      => ['survey.suppliers_id' => $suppliers_id]
                    + getEntitiesRestrictCriteria('orders', 'entities_id', '', true),
            ])->current();
            if ((int) $mark['nb'] > 0) {
                $quality = ['note' => round((float) $mark['note'], 1), 'count' => (int) $mark['nb']];
            }
        }

        $in_progress = [
            (int) $config->getDraftState(),
            (int) $config->getWaitingForApprovalState(),
            (int) $config->getApprovedState(),
            (int) $config->getPartiallyDeliveredState(),
        ];
        $where = [
            'suppliers_id'                => $suppliers_id,
            'is_template'                 => 0,
            'is_deleted'                  => 0,
            'plugin_order_orderstates_id' => $in_progress,
        ] + getEntitiesRestrictCriteria(PluginOrderOrder::getTable(), '', '', true);

        return [
            'name'        => $supplier->fields['name'],
            'contacts'    => $contacts,
            'references'  => $references,
            'quality'     => $quality,
            'in_progress' => countElementsInTable(PluginOrderOrder::getTable(), $where),
            'late'        => countElementsInTable(PluginOrderOrder::getTable(), $where + ['is_late' => 1]),
        ];
    }


    /**
     * Active references sold by the supplier, visible in the entity of the order
     */
    private static function getSupplierReferences(int $suppliers_id, int $entities_id, int $references_id = 0): DBmysqlIterator
    {
        /** @var DBmysql $DB */
        global $DB;

        $where = [
            's.suppliers_id' => $suppliers_id,
            'r.is_active'    => 1,
            'r.is_deleted'   => 0,
            'r.itemtype'     => array_values(PluginOrderOrder_Item::getClasses()),
        ] + getEntitiesRestrictCriteria('r', '', $entities_id, true);
        if ($references_id > 0) {
            $where['r.id'] = $references_id;
        }

        return $DB->request([
            'SELECT'     => ['r.id', 'r.name', 'r.itemtype', 's.reference_code', 's.price_taxfree'],
            'FROM'       => PluginOrderReference_Supplier::getTable() . ' AS s',
            'INNER JOIN' => [
                PluginOrderReference::getTable() . ' AS r' => ['ON' => ['s' => 'plugin_order_references_id', 'r' => 'id']],
            ],
            'WHERE'      => $where,
            'ORDER'      => ['r.itemtype', 'r.name'],
        ]);
    }


    /**
     * Value of a budget and the part already used by the orders not canceled, tax free
     *
     * @return array{name: string, value: float, used: float}|null
     */
    public static function getBudgetData(int $budgets_id): ?array
    {
        /** @var DBmysql $DB */
        global $DB;

        $budget = new Budget();
        if ($budgets_id <= 0 || !$budget->can($budgets_id, READ)) {
            return null;
        }

        $config = PluginOrderConfig::getConfig();
        $orders = PluginOrderOrder::getTable();
        $where  = [
            'o.budgets_id'  => $budgets_id,
            'o.is_template' => 0,
            'o.is_deleted'  => 0,
            'NOT'           => ['o.plugin_order_orderstates_id' => (int) $config->getCanceledState()],
        ];

        $items = $DB->request([
            'SELECT'     => ['SUM' => 'i.price_discounted AS total'],
            'FROM'       => PluginOrderOrder_Item::getTable() . ' AS i',
            'INNER JOIN' => [$orders . ' AS o' => ['ON' => ['i' => 'plugin_order_orders_id', 'o' => 'id']]],
            'WHERE'      => $where,
        ])->current();
        $port = $DB->request([
            'SELECT' => ['SUM' => 'o.port_price AS total'],
            'FROM'   => $orders . ' AS o',
            'WHERE'  => $where,
        ])->current();

        return [
            'name'  => (string) $budget->fields['name'],
            'value' => (float) $budget->fields['value'],
            'used'  => (float) $items['total'] + (float) $port['total'],
        ];
    }


    /**
     * Checks the posted order and its lines, then creates them
     *
     * @param array<string, mixed> $post
     * @return int|false the new order
     */
    public function createOrder(array $post): int|false
    {
        /** @var DBmysql $DB */
        global $DB;

        $config   = PluginOrderConfig::getConfig();
        $defaults = self::getOrderDefaults();
        $input    = array_intersect_key($post, $defaults);
        unset($input['templates_id']);

        foreach ($input as $field => $value) {
            if (is_array($value)) {
                unset($input[$field]);
            }
        }

        $entities_id = (int) ($input['entities_id'] ?? $_SESSION['glpiactive_entity']);
        // Stop here: the checks below (duplicate number) may not run on an entity the user can't see
        if (!Session::haveAccessToEntity($entities_id)) {
            $this->addError(0, __('You do not have access to this entity', 'order'));
            return false;
        }

        $suppliers_id = (int) ($input['suppliers_id'] ?? 0);
        $supplier     = new Supplier();
        if ($suppliers_id <= 0 || !$supplier->can($suppliers_id, READ)) {
            $this->addError(1, __('A supplier is mandatory', 'order'));
        } elseif (
            (int) ($input['contacts_id'] ?? 0) > 0
            && countElementsInTable(Contact_Supplier::getTable(), [
                'suppliers_id' => $suppliers_id,
                'contacts_id'  => (int) $input['contacts_id'],
            ]) === 0
        ) {
            $input['contacts_id'] = 0;
        }

        $budget = new Budget();
        if ((int) ($input['budgets_id'] ?? 0) > 0 && !$budget->can((int) $input['budgets_id'], READ)) {
            $input['budgets_id'] = 0;
        }

        $num_order = trim((string) ($input['num_order'] ?? ''));
        if ($num_order === '') {
            $this->addError(2, __('An order number is mandatory !', 'order'));
        } elseif (self::getOrderNumberDuplicate($num_order, $entities_id)['exists']) {
            $this->addError(2, __('An order with the same number already exists', 'order'));
        }

        if (
            $config->isAccountSectionDisplayed()
            && $config->isAccountSectionMandatory()
            && (int) ($input['plugin_order_accountsections_id'] ?? 0) === 0
        ) {
            $this->addError(2, __('An account section is mandatory !', 'order'));
        }

        $lines = $this->checkOrderLines((array) ($post['lines'] ?? []), $suppliers_id, $entities_id);

        if ($this->errors !== []) {
            return false;
        }

        $input['entities_id']                 = $entities_id;
        $input['is_template']                 = 0;
        $input['plugin_order_orderstates_id'] = $config->getDraftState();
        $input['duedate']                     = ($input['duedate'] ?? '') !== '' ? $input['duedate'] : 'NULL';

        // Documents of the template, copied by PluginOrderOrder::post_addItem()
        $templates_id = (int) ($post['templates_id'] ?? 0);
        $template     = new PluginOrderOrder();
        if ($templates_id > 0 && $template->getFromDB($templates_id) && $template->fields['is_template'] && $template->can($templates_id, READ)) {
            $input['_oldID'] = $templates_id;
        }

        $order = new PluginOrderOrder();
        if (!$order->can(-1, CREATE, $input)) {
            $this->addError(0, __('You do not have access to this entity', 'order'));
            return false;
        }

        $orders_id = $order->add($input);
        if (!$orders_id) {
            // Errors of PluginOrderOrder::prepareInputForAdd(), already in the session
            $this->error_step = 2;
            return false;
        }

        $this->addOrderLines($order, $lines);

        if (!empty($post['save_template']) && PluginOrderOrder::canCreate()) {
            $template_input = $input;
            unset($template_input['_oldID']);
            $template = new PluginOrderOrder();
            $templates_id = $template->add([
                'is_template'   => 1,
                'template_name' => $input['name'] ?? $input['num_order'],
            ] + $template_input);
            if ($templates_id && $template->getFromDB($templates_id)) {
                // Free references belong to the order: the template keeps the catalog lines
                $this->addOrderLines($template, array_values(array_filter($lines, static fn(array $line): bool => !$line['free'])));
            }
        }

        if (!empty($post['ask_validation']) && $config->useValidation() && $order->getFromDB($orders_id)) {
            $order->updateOrderStatus($orders_id, $config->getWaitingForApprovalState());
            Session::addMessageAfterRedirect(__s("Order validation successfully requested", "order"));
        }

        return $orders_id;
    }


    /**
     * Checks the posted lines: references sold by the supplier in the entity, quantities, prices,
     * discounts, VAT and analytic natures
     *
     * @param array<mixed> $posted
     * @return list<array<string, mixed>>
     */
    private function checkOrderLines(array $posted, int $suppliers_id, int $entities_id): array
    {
        $config   = PluginOrderConfig::getConfig();
        $taxes    = array_column(self::getOptions(PluginOrderOrderTax::class), 'id');
        $lines    = [];

        foreach ($posted as $line) {
            if (!is_array($line)) {
                continue;
            }

            $free     = !empty($line['free']);
            $quantity = (int) ($line['quantity'] ?? 0);
            $price    = (float) ($line['price'] ?? 0);
            $discount = (float) ($line['discount'] ?? 0);
            $taxes_id = (int) ($line['taxes_id'] ?? 0);
            $analytic = (int) ($line['analytic_id'] ?? 0);

            if ($quantity < 1 || $price < 0) {
                $this->addError(3, __('The quantity and the price of each line must be positive', 'order'));
                continue;
            }

            if ($discount < 0 || $discount > 100) {
                $this->addError(3, __("The discount pourcentage must be between 0 and 100", "order"));
                continue;
            }

            if (!in_array($taxes_id, $taxes, true)) {
                $taxes_id = (int) $config->getDefaultTaxes();
            }

            if ($config->isAnalyticNatureDisplayed() && $config->isAnalyticNatureMandatory() && $analytic === 0) {
                $this->addError(3, __('An analytic nature is mandatory !', 'order'));
                continue;
            }

            if ($free) {
                $name = trim((string) ($line['name'] ?? ''));
                if (!$config->useFreeReference() || $name === '') {
                    $this->addError(3, __('Cannot create reference without a name', 'order'));
                    continue;
                }

                $lines[] = [
                    'free'         => true,
                    'name'         => $name,
                    'reference_id' => 0,
                    'itemtype'     => PluginOrderReferenceFree::class,
                ] + ['quantity' => $quantity, 'price' => $price, 'discount' => $discount, 'taxes_id' => $taxes_id, 'analytic' => $analytic];
                continue;
            }

            $references_id = (int) ($line['reference_id'] ?? 0);
            $reference     = $suppliers_id > 0 && $references_id > 0
                ? self::getSupplierReferences($suppliers_id, $entities_id, $references_id)->current()
                : null;
            if ($reference === null) {
                $this->addError(3, __('A product reference is not sold by the supplier in this entity', 'order'));
                continue;
            }

            $lines[] = [
                'free'         => false,
                'name'         => (string) $reference['name'],
                'reference_id' => $references_id,
                'itemtype'     => (string) $reference['itemtype'],
            ] + ['quantity' => $quantity, 'price' => $price, 'discount' => $discount, 'taxes_id' => $taxes_id, 'analytic' => $analytic];
        }

        return $lines;
    }


    /**
     * Adds the checked lines to the order, as the line form of the order (front/order.form.php)
     *
     * @param list<array<string, mixed>> $lines
     */
    private function addOrderLines(PluginOrderOrder $order, array $lines): void
    {
        $order_item = new PluginOrderOrder_Item();
        foreach ($lines as $line) {
            $references_id = (int) $line['reference_id'];
            if ($line['free']) {
                $free          = new PluginOrderReferenceFree();
                $references_id = (int) $free->add([
                    'entities_id'            => $order->fields['entities_id'],
                    'is_recursive'           => $order->fields['is_recursive'],
                    'name'                   => $line['name'],
                    'itemtype'               => PluginOrderReferenceFree::class,
                    'plugin_order_orders_id' => $order->getID(),
                ]);
                if ($references_id <= 0) {
                    continue;
                }
            }

            $order->addHistory(
                PluginOrderOrder::class,
                '',
                sprintf(
                    '%s %s (%s : %d %s : %s)',
                    __('Add reference', 'order'),
                    $line['name'],
                    __('Quantity', 'order'),
                    $line['quantity'],
                    __('Discount (%)', 'order'),
                    $line['discount'],
                ),
                $order->getID(),
            );
            $order_item->addDetails(
                $references_id,
                $line['itemtype'],
                $order->getID(),
                $line['quantity'],
                $line['price'],
                $line['discount'],
                $line['taxes_id'],
                $line['analytic'],
            );
        }
    }


    // ------------------------------------------------------------ Reference

    /**
     * Context of templates/wizard_reference.html.twig
     *
     * @param array<string, mixed>|null $values posted values, shown again after an error
     * @param list<array<string, mixed>>|null $suppliers posted suppliers
     * @return array<string, mixed>
     */
    public function getReferenceContext(?array $values = null, ?array $suppliers = null): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $itemtypes = [];
        $counts    = [];
        foreach (
            $DB->request([
                'SELECT' => ['itemtype', 'COUNT' => 'id AS nb'],
                'FROM'   => PluginOrderReference::getTable(),
                'WHERE'  => ['is_deleted' => 0] + getEntitiesRestrictCriteria(PluginOrderReference::getTable(), '', '', true),
                'GROUP'  => 'itemtype',
            ]) as $row
        ) {
            $counts[$row['itemtype']] = (int) $row['nb'];
        }

        foreach (PluginOrderOrder_Item::getClasses() as $itemtype) {
            $item = getItemForItemtype($itemtype);
            if ($item === false) {
                continue;
            }

            // Dropdowns of GLPI giving the type and the model of the type of item, if any
            $specs = [];
            foreach (['types_id' => 'Type', 'models_id' => 'Model'] as $field => $suffix) {
                if (is_a($itemtype . $suffix, CommonDropdown::class, true)) {
                    $specs[$field] = $itemtype . $suffix;
                }
            }

            $itemtypes[] = [
                'itemtype' => $itemtype,
                'name'     => $item::getTypeName(1),
                'icon'     => $item::getIcon(),
                'count'    => $counts[$itemtype] ?? 0,
                'specs'    => $specs,
            ];
        }

        $defaults = [
            'itemtype'                => '',
            'name'                    => '',
            'manufacturers_id'        => 0,
            'manufacturers_reference' => '',
            'types_id'                => 0,
            'models_id'               => 0,
            'templates_id'            => 0,
            'entities_id'             => (int) $_SESSION['glpiactive_entity'],
            'is_recursive'            => 0,
            'is_active'               => 1,
            'ecotax_price'            => 0,
            'comment'                 => '',
        ];
        // "Create another reference afterwards": the same type of item, from the identification
        $step  = $this->error_step;
        $again = (string) ($_GET['itemtype'] ?? '');
        if ($values === null && in_array($again, PluginOrderOrder_Item::getClasses(), true)) {
            $defaults['itemtype'] = $again;
            $step                  = 1;
        }

        $values = $values !== null ? array_intersect_key($values, $defaults) + $defaults : $defaults;

        return $this->getCommonContext('reference', $step) + [
            'itemtypes' => $itemtypes,
            'values'    => $values,
            'suppliers' => $suppliers ?? [],
            'again'     => !empty($_GET['again']),
        ];
    }


    /**
     * Types, models and templates of a type of item, for the reference wizard
     *
     * @return array{types: list<array{id: int, name: string}>|null, models: list<array{id: int, name: string}>|null, templates: list<array{id: int, name: string}>|null}|null
     */
    public static function getReferenceSpecifications(string $itemtype, int $entities_id): ?array
    {
        /** @var DBmysql $DB */
        global $DB;

        if (!in_array($itemtype, PluginOrderOrder_Item::getClasses(), true)) {
            return null;
        }

        $types  = null;
        $models = null;
        if (is_a($itemtype . 'Type', CommonDBTM::class, true)) {
            $types = self::getOptions($itemtype . 'Type', [], $entities_id);
        }

        if (is_a($itemtype . 'Model', CommonDBTM::class, true)) {
            $models = self::getOptions($itemtype . 'Model', [], $entities_id);
        }

        $templates = null;
        $table     = $itemtype::getTable();
        if ($DB->fieldExists($table, 'is_template') && $DB->fieldExists($table, 'template_name')) {
            $templates = [];
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'template_name'],
                    'FROM'   => $table,
                    'WHERE'  => [
                        'entities_id'   => $entities_id,
                        'is_template'   => 1,
                        'template_name' => ['<>', ''],
                    ],
                    'ORDER'  => 'template_name',
                ]) as $row
            ) {
                $templates[] = ['id' => (int) $row['id'], 'name' => (string) $row['template_name']];
            }
        }

        return ['types' => $types, 'models' => $models, 'templates' => $templates];
    }


    /**
     * Reference of the same name in the entity, which forbids the creation
     *
     * @return array{exists: bool, url: string|null}
     */
    public static function getReferenceDuplicate(string $name, int $entities_id): array
    {
        /** @var DBmysql $DB */
        global $DB;

        // Not getFromDBByCrit(), which finds nothing when several references match: the
        // comparison of the database ignores the case ("HP PRO Mini" and "HP Pro Mini")
        $reference = new PluginOrderReference();
        $found     = false;
        if ($name !== '') {
            $row   = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => PluginOrderReference::getTable(),
                'WHERE'  => ['name' => $name, 'entities_id' => $entities_id],
                'ORDER'  => ['id'],
                'LIMIT'  => 1,
            ])->current();
            $found = $row !== null && $reference->getFromDB((int) $row['id']);
        }

        return [
            'exists' => $found,
            'url'    => $found && $reference->can($reference->getID(), READ) ? $reference->getLinkURL() : null,
        ];
    }


    /**
     * Order of the same number in the entity (templates left out, the trash included), which
     * forbids the creation
     *
     * @return array{exists: bool, url: string|null}
     */
    public static function getOrderNumberDuplicate(string $num_order, int $entities_id): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $order = new PluginOrderOrder();
        $found = false;
        if ($num_order !== '') {
            $row   = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => PluginOrderOrder::getTable(),
                'WHERE'  => [
                    'num_order'   => $num_order,
                    'entities_id' => $entities_id,
                    'is_template' => 0,
                ],
                'ORDER'  => ['id'],
                'LIMIT'  => 1,
            ])->current();
            $found = $row !== null && $order->getFromDB((int) $row['id']);
        }

        return [
            'exists' => $found,
            'url'    => $found && $order->can($order->getID(), READ) ? $order->getLinkURL() : null,
        ];
    }


    /**
     * Last modified references of a type of item in the active entities, shown under the choice of
     * the type to avoid creating a reference which already exists
     *
     * @return array{total: int, items: list<array{name: string, url: string, model: string, suppliers: int, is_active: bool}>, url_all: string}|null
     */
    public static function getReferenceList(string $itemtype): ?array
    {
        /** @var DBmysql $DB */
        global $DB;

        if (!PluginOrderReference::canView() || !in_array($itemtype, PluginOrderOrder_Item::getClasses(), true)) {
            return null;
        }

        $table = PluginOrderReference::getTable();
        $where = [
            'itemtype'   => $itemtype,
            'is_deleted' => 0,
        ] + getEntitiesRestrictCriteria($table, 'entities_id', '', true);

        $model_itemtype = is_a($itemtype . 'Model', CommonDBTM::class, true) ? $itemtype . 'Model' : null;
        $rows           = iterator_to_array($DB->request([
            'SELECT' => ['id', 'name', 'models_id', 'is_active'],
            'FROM'   => $table,
            'WHERE'  => $where,
            'ORDER'  => ['date_mod DESC', 'name'],
            'LIMIT'  => PluginOrderDashboard::LIST_LIMIT,
        ]), false);

        $suppliers = [];
        if ($rows !== []) {
            foreach (
                $DB->request([
                    'SELECT' => [
                        'plugin_order_references_id',
                        new QueryExpression('COUNT(*) AS ' . DBmysql::quoteName('nb')),
                    ],
                    'FROM'   => PluginOrderReference_Supplier::getTable(),
                    'WHERE'  => ['plugin_order_references_id' => array_column($rows, 'id')],
                    'GROUPBY' => 'plugin_order_references_id',
                ]) as $row
            ) {
                $suppliers[(int) $row['plugin_order_references_id']] = (int) $row['nb'];
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $id      = (int) $row['id'];
            $items[] = [
                'name'      => (string) $row['name'],
                'url'       => PluginOrderReference::getFormURLWithID($id),
                'model'     => $model_itemtype !== null && $row['models_id'] > 0
                    ? Dropdown::getDropdownName($model_itemtype::getTable(), (int) $row['models_id'], false, false)
                    : '',
                'suppliers' => $suppliers[$id] ?? 0,
                'is_active' => (bool) $row['is_active'],
            ];
        }

        return [
            'total'   => countElementsInTable($table, $where),
            'items'   => $items,
            'url_all' => PluginOrderDashboard::getSearchLink(PluginOrderReference::class, [
                ['field' => 3, 'searchtype' => 'equals', 'value' => $itemtype],
            ]),
        ];
    }


    /**
     * Checks the posted reference and its suppliers, then creates them
     *
     * @param array<string, mixed> $post
     * @return int|false the new reference
     */
    public function createReference(array $post): int|false
    {
        $values = $this->getReferenceContext()['values'];
        $input  = array_intersect_key($post, $values);
        foreach ($input as $field => $value) {
            if (is_array($value)) {
                unset($input[$field]);
            }
        }

        $itemtype = (string) ($input['itemtype'] ?? '');
        if (!in_array($itemtype, PluginOrderOrder_Item::getClasses(), true)) {
            $this->addError(0, __('Cannot create reference without a type', 'order'));
            return false;
        }

        $entities_id = (int) ($input['entities_id'] ?? $_SESSION['glpiactive_entity']);
        // Stop here: the checks below (duplicate name) may not run on an entity the user can't see
        if (!Session::haveAccessToEntity($entities_id)) {
            $this->addError(1, __('You do not have access to this entity', 'order'));
            return false;
        }

        $input['name'] = trim((string) ($input['name'] ?? ''));
        if ($input['name'] === '') {
            $this->addError(1, __('Cannot create reference without a name', 'order'));
        } elseif (self::getReferenceDuplicate($input['name'], $entities_id)['exists']) {
            $this->addError(1, __('A reference with the same name still exists', 'order'));
        }

        // Type, model and template: only those of the type of item, visible in the entity
        $specifications = self::getReferenceSpecifications($itemtype, $entities_id) ?? [];
        foreach (['types_id' => 'types', 'models_id' => 'models', 'templates_id' => 'templates'] as $field => $list) {
            $ids = array_column($specifications[$list] ?? [], 'id');
            if (!in_array((int) ($input[$field] ?? 0), $ids, true)) {
                $input[$field] = 0;
            }
        }

        $suppliers = $this->checkReferenceSuppliers((array) ($post['suppliers'] ?? []));

        if ($this->errors !== []) {
            return false;
        }

        $input['entities_id'] = $entities_id;
        $reference = new PluginOrderReference();
        if (!$reference->can(-1, CREATE, $input)) {
            $this->addError(1, __('You do not have access to this entity', 'order'));
            return false;
        }

        $references_id = $reference->add($input);
        if (!$references_id) {
            $this->error_step = 1;
            return false;
        }

        $reference_supplier = new PluginOrderReference_Supplier();
        foreach ($suppliers as $supplier) {
            $reference_supplier->add([
                'entities_id'                => $reference->fields['entities_id'],
                'is_recursive'               => $reference->fields['is_recursive'],
                'plugin_order_references_id' => $references_id,
            ] + $supplier);
        }

        return $references_id;
    }


    /**
     * @param array<mixed> $posted
     * @return list<array{suppliers_id: int, reference_code: string, price_taxfree: float}>
     */
    private function checkReferenceSuppliers(array $posted): array
    {
        $supplier  = new Supplier();
        $suppliers = [];
        foreach ($posted as $line) {
            if (!is_array($line)) {
                continue;
            }

            $suppliers_id = (int) ($line['suppliers_id'] ?? 0);
            if ($suppliers_id <= 0 || isset($suppliers[$suppliers_id]) || !$supplier->can($suppliers_id, READ)) {
                continue;
            }

            $price = (float) ($line['price'] ?? 0);
            if ($price < 0) {
                $this->addError(2, __('The quantity and the price of each line must be positive', 'order'));
                continue;
            }

            $suppliers[$suppliers_id] = [
                'suppliers_id'   => $suppliers_id,
                'reference_code' => trim((string) ($line['code'] ?? '')),
                'price_taxfree'  => $price,
            ];
        }

        return array_values($suppliers);
    }


    // ----------------------------------------------------------------- Bill

    /**
     * Context of templates/wizard_bill.html.twig
     *
     * @param array<string, mixed>|null $values posted values, shown again after an error
     * @return array<string, mixed>
     */
    public function getBillContext(int $orders_id = 0, ?array $values = null): array
    {
        $order = new PluginOrderOrder();
        if ($orders_id > 0 && (!$order->getFromDB($orders_id) || !$order->can($orders_id, READ))) {
            $orders_id = 0;
        }

        $defaults = [
            'suppliers_id'               => $orders_id > 0 ? (int) $order->fields['suppliers_id'] : 0,
            'plugin_order_orders_id'     => $orders_id,
            'entities_id'                => (int) $_SESSION['glpiactive_entity'],
            'number'                     => '',
            'name'                       => '',
            'plugin_order_billtypes_id'  => 0,
            'billdate'                   => date('Y-m-d'),
            'validationdate'             => '',
            'users_id_validation'        => 0,
            'value'                      => '',
            'plugin_order_billstates_id' => PluginOrderBillState::NOTPAID,
            'comment'                    => '',
        ];
        $values = $values !== null ? array_intersect_key($values, $defaults) + $defaults : $defaults;

        return $this->getCommonContext('bill', $this->error_step) + [
            'values' => $values,
            'lines'  => array_map(intval(...), (array) ($_POST['lines'] ?? [])),
            'states' => [
                PluginOrderBillState::NOTPAID => __('Being paid', 'order'),
                PluginOrderBillState::PAID    => __('Paid', 'order'),
            ],
        ];
    }


    /**
     * Orders of the supplier with delivered items not billed yet
     *
     * @return list<array<string, mixed>>|null null when the supplier may not be viewed
     */
    public static function getBillableOrders(int $suppliers_id): ?array
    {
        $supplier = new Supplier();
        if ($suppliers_id <= 0 || !$supplier->can($suppliers_id, READ)) {
            return null;
        }

        $orders = [];
        foreach (self::getBillableOrdersIterator(['o.suppliers_id' => $suppliers_id]) as $row) {
            $orders[] = [
                'id'          => (int) $row['id'],
                'name'        => (string) $row['name'],
                'num_order'   => (string) $row['num_order'],
                'entities_id' => (int) $row['entities_id'],
                'entity'      => Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
                'state'       => Dropdown::getDropdownName(PluginOrderOrderState::getTable(), (int) $row['plugin_order_orderstates_id']),
                'color'       => PluginOrderDashboard::getOrderStateColor((int) $row['plugin_order_orderstates_id']),
                'items'       => (int) $row['nb'],
                'total'       => (float) $row['total'],
            ];
        }

        return $orders;
    }


    /**
     * @param array<mixed> $where
     */
    private static function getBillableOrdersIterator(array $where): DBmysqlIterator
    {
        /** @var DBmysql $DB */
        global $DB;

        $config = PluginOrderConfig::getConfig();

        return $DB->request([
            'SELECT'     => [
                'o.id', 'o.name', 'o.num_order', 'o.entities_id', 'o.plugin_order_orderstates_id',
                'COUNT' => 'i.id AS nb',
                'SUM'   => 'i.price_ati AS total',
            ],
            'FROM'       => PluginOrderOrder::getTable() . ' AS o',
            'INNER JOIN' => [
                PluginOrderOrder_Item::getTable() . ' AS i' => ['ON' => ['i' => 'plugin_order_orders_id', 'o' => 'id']],
            ],
            'WHERE'      => $where + [
                'o.is_template'           => 0,
                'o.is_deleted'            => 0,
                'i.states_id'             => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
                'i.plugin_order_bills_id' => 0,
                'NOT'                     => ['o.plugin_order_orderstates_id' => (int) $config->getCanceledState()],
            ] + getEntitiesRestrictCriteria('o', 'entities_id', '', true),
            'GROUPBY'    => ['o.id'],
            'ORDER'      => ['o.order_date', 'o.id'],
        ]);
    }


    /**
     * Delivered items of the order not billed yet
     *
     * @return list<array<string, mixed>>|null null when the order may not be updated
     */
    public static function getBillableLines(int $orders_id): ?array
    {
        /** @var DBmysql $DB */
        global $DB;

        $order = new PluginOrderOrder();
        if ($orders_id <= 0 || !$order->can($orders_id, UPDATE)) {
            return null;
        }

        $lines = [];
        foreach (
            $DB->request([
                'FROM'  => PluginOrderOrder_Item::getTable(),
                'WHERE' => [
                    'plugin_order_orders_id' => $orders_id,
                    'states_id'              => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
                    'plugin_order_bills_id'  => 0,
                ],
                'ORDER' => ['plugin_order_references_id', 'id'],
            ]) as $row
        ) {
            $itemtype  = (string) $row['itemtype'];
            $item      = getItemForItemtype($itemtype);
            $ref_table = $itemtype === PluginOrderReferenceFree::class
                ? PluginOrderReferenceFree::getTable()
                : PluginOrderReference::getTable();

            $asset = '';
            if ((int) $row['items_id'] > 0 && $item !== false && $item->getFromDB((int) $row['items_id'])) {
                $asset = (string) $item->getName();
            }

            $lines[] = [
                'id'        => (int) $row['id'],
                'type'      => $item !== false ? $item::getTypeName(1) : $itemtype,
                'reference' => Dropdown::getDropdownName($ref_table, (int) $row['plugin_order_references_id']),
                'asset'     => $asset,
                'delivered' => Html::convDate((string) $row['delivery_date']),
                'price'     => (float) $row['price_discounted'],
                'price_ati' => (float) $row['price_ati'],
            ];
        }

        return $lines;
    }


    /**
     * Checks the posted bill and its items, then creates the bill and links the items to it
     *
     * @param array<string, mixed> $post
     * @return int|false the new bill
     */
    public function createBill(array $post): int|false
    {
        $values = $this->getBillContext()['values'];
        $input  = array_intersect_key($post, $values);
        foreach ($input as $field => $value) {
            if (is_array($value)) {
                unset($input[$field]);
            }
        }

        $suppliers_id = (int) ($input['suppliers_id'] ?? 0);
        $supplier     = new Supplier();
        if ($suppliers_id <= 0 || !$supplier->can($suppliers_id, READ)) {
            $this->addError(0, __('A supplier is mandatory', 'order'));
        }

        $orders_id = (int) ($input['plugin_order_orders_id'] ?? 0);
        $order     = new PluginOrderOrder();
        $lines     = [];
        if ($orders_id > 0) {
            if (
                !$order->can($orders_id, UPDATE)
                || (int) $order->fields['suppliers_id'] !== $suppliers_id
                || $order->fields['is_template']
            ) {
                $this->addError(0, __('The order may not be billed for this supplier', 'order'));
            } else {
                // Only the delivered items of the order not billed yet
                $billable = array_column(self::getBillableLines($orders_id) ?? [], 'id');
                $lines    = array_values(array_intersect(array_map(intval(...), (array) ($post['lines'] ?? [])), $billable));
                $input['entities_id']  = $order->fields['entities_id'];
                $input['is_recursive'] = $order->fields['is_recursive'];
            }
        } else {
            $input['entities_id'] = (int) ($input['entities_id'] ?? $_SESSION['glpiactive_entity']);
            if (!Session::haveAccessToEntity($input['entities_id'])) {
                $this->addError(1, __('You do not have access to this entity', 'order'));
            }
        }

        if (trim((string) ($input['number'] ?? '')) === '') {
            $this->addError(1, __('A bill number is mandatory', 'order'));
        }

        $state = (int) ($input['plugin_order_billstates_id'] ?? PluginOrderBillState::NOTPAID);
        $input['plugin_order_billstates_id'] = $state === PluginOrderBillState::PAID ? PluginOrderBillState::PAID : PluginOrderBillState::NOTPAID;
        $input['value']                      = (float) str_replace(',', '.', (string) ($input['value'] ?? 0));
        foreach (['billdate', 'validationdate'] as $date) {
            if (($input[$date] ?? '') === '') {
                $input[$date] = 'NULL';
            }
        }

        if ($this->errors !== []) {
            return false;
        }

        $bill = new PluginOrderBill();
        if (!$bill->can(-1, CREATE, $input)) {
            $this->addError(1, __('You do not have access to this entity', 'order'));
            return false;
        }

        $bills_id = $bill->add($input);
        if (!$bills_id) {
            $this->error_step = 1;
            return false;
        }

        if ($lines !== []) {
            $this->linkBillLines($bill, $lines);
            PluginOrderOrder::updateBillState($orders_id);
        }

        return $bills_id;
    }


    /**
     * Links the items to the bill, as the "Bills" tab of the order (front/bill.form.php)
     *
     * @param list<int> $lines
     */
    private function linkBillLines(PluginOrderBill $bill, array $lines): void
    {
        $config     = PluginOrderConfig::getConfig();
        $order_item = new PluginOrderOrder_Item();
        foreach ($lines as $id) {
            $input = [
                'id'                         => $id,
                'plugin_order_bills_id'      => $bill->getID(),
                'plugin_order_billstates_id' => $bill->fields['plugin_order_billstates_id'],
            ];
            if (!$order_item->can($id, UPDATE, $input) || !$order_item->update($input)) {
                continue;
            }

            if (!$config->canAddBillDetails() || (int) $order_item->fields['items_id'] === 0) {
                continue;
            }

            $infocom = new Infocom();
            if ($infocom->getFromDBforDevice($order_item->fields['itemtype'], $order_item->fields['items_id'])) {
                $infocom_input = [
                    'id'            => $infocom->getID(),
                    'bill'          => $bill->fields['number'],
                    'warranty_date' => $bill->fields['billdate'],
                ];
                if ($infocom->can($infocom->getID(), UPDATE, $infocom_input)) {
                    $infocom->update($infocom_input);
                }
            }
        }
    }
}
