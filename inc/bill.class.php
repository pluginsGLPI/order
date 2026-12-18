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

use Glpi\Application\View\TemplateRenderer;

class PluginOrderBill extends CommonDropdown
{
    public static string $rightname  = 'plugin_order_bill';

    public bool $dohistory         = true;

    public $first_level_menu  = "plugins";

    public $second_level_menu = "order";


    public static function getTypeName($nb = 0)
    {
        return __s("Bill", "order");
    }


    public function post_getEmpty()
    {
        $this->fields['value'] = 0;
    }


    public function prepareInputForAdd($input)
    {
        if (
            !isset($input["number"])
            || $input["number"] == ''
        ) {
            Session::addMessageAfterRedirect(__s("A bill number is mandatory", "order"), false, ERROR);
            return [];
        }

        return parent::prepareInputForAdd($input);
    }


    public function prepareInputForUpdate($input)
    {
        // The number stays mandatory: it may not be emptied
        if (isset($input['number']) && trim((string) $input['number']) === '') {
            Session::addMessageAfterRedirect(__s("A bill number is mandatory", "order"), false, ERROR);
            return false;
        }

        return parent::prepareInputForUpdate($input);
    }


    public function getAdditionalFields()
    {
        return [
            [
                'name'  => 'suppliers_id',
                'label' => __s("Supplier"),
                'type'  => 'dropdownValue',
            ],
            [
                'name'  => 'value',
                'label' => __s("Value"),
                'type'  => 'text',
            ],
            [
                'name'  => 'number',
                'label' => _x("phone", "Number"),
                'type'  => 'text',
                'mandatory' => true,
                // Red asterisk and required input in the form of the core (dropdown_form.html.twig)
                'form_params' => ['required' => true],
            ],
            [
                'name'  => 'billdate',
                'label' => __s("Date"),
                'type'  => 'date',
            ],
            [
                'name'  => 'plugin_order_billtypes_id',
                'label' => __s("Type"),
                'type'  => 'dropdownValue',
            ],
            [
                'name'  => 'plugin_order_billstates_id',
                'label' => __s("Status"),
                'type'  => 'dropdownValue',
            ],
            [
                'name'  => 'plugin_order_orders_id',
                'label' => __s("Order", "order"),
                'type'  => 'dropdownValue',
            ],
            [
                'name'  => 'users_id_validation',
                'label' => __s("Approver"),
                'type'  => 'UserDropdown',
            ],
            [
                'name'  => 'validationdate',
                'label' => __s("Approval date"),
                'type'  => 'date',
            ],
        ];
    }


    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab(self::class, $ong, $options);
        $this->addStandardTab(Document_Item::class, $ong, $options);
        $this->addStandardTab(Notepad::class, $ong, $options);
        $this->addStandardTab(Log::class, $ong, $options);

        return $ong;
    }

    public function rawSearchOptions()
    {
        return [[
            'id'            => 'common',
            'name'          => __s('Bill', 'order'),
        ], [
            'id'            => 1,
            'table'         => self::getTable(),
            'field'         => 'number',
            'name'          => _x('phone', 'Number'),
            'datatype'      => 'itemlink',
        ], [
            'id'            => 2,
            'table'         => self::getTable(),
            'field'         => 'billdate',
            'name'          => __s('Date'),
            'datatype'      => 'datetime',
        ], [
            'id'            => 3,
            'table'         => self::getTable(),
            'field'         => 'validationdate',
            'name'          => __s('Approval date'),
            'datatype'      => 'datetime',
        ], [
            'id'            => 4,
            'table'         => User::getTable(),
            'field'         => 'name',
            'linkfield'     => 'users_id_validation',
            'name'          => __s('Approver'),
        ], [
            'id'            => 5,
            'table'         => PluginOrderBillType::getTable(),
            'field'         => 'name',
            'name'          => __s('Type'),
        ], [
            'id'            => 6,
            'table'         => PluginOrderBillState::getTable(),
            'field'         => 'name',
            'name'          => __s('Status'),
        ], [
            'id'            => 7,
            'table'         => Supplier::getTable(),
            'field'         => 'name',
            'name'          => __s('Supplier'),
            'datatype'      => 'itemlink',
            'itemlink_type' => 'Supplier',
        ], [
            'id'            => 8,
            'table'         => PluginOrderOrder::getTable(),
            'field'         => 'name',
            'name'          => __s('Order', 'order'),
            'datatype'      => 'itemlink',
            'itemlink_type' => 'PluginOrderOrder',
        ], [
            'id'            => 9,
            'table'         => self::getTable(),
            'field'         => 'name',
            'name'          => __s('Name'),
            'datatype'      => 'itemlink',
        ], [
            'id'            => 10,
            'table'         => PluginOrderOrder::getTable(),
            'field'         => 'num_order',
            'name'          => __s('Order number', 'order'),
            'datatype'      => 'text',
            'itemlink_type' => 'PluginOrderOrder',
            'massiveaction' => false,
        ], [
            'id'            => 11,
            'table'         => self::getTable(),
            'field'         => 'value',
            'name'          => __('Value'),
            'datatype'      => 'decimal',
        ],[
            'id'            => 16,
            'table'         => self::getTable(),
            'field'         => 'comment',
            'name'          => __s('Description'),
            'datatype'      => 'text',
        ], [
            'id'            => 30,
            'table'         => self::getTable(),
            'field'         => 'id',
            'name'          => __s('ID'),
        ], [
            'id'            => 80,
            'table'         => 'glpi_entities',
            'field'         => 'completename',
            'name'          => __s('Entity'),
        ], [
            'id'            => 86,
            'table'         => self::getTable(),
            'field'         => 'is_recursive',
            'name'          => __s('Child entities'),
            'datatype'      => 'bool',
            'massiveaction' => false,
        ]];
    }


    /**
     * Tab "Associated items" of a bill: the order lines it bills, in the entities of the bill
     */
    public static function showItems(PluginOrderBill $bill)
    {
        TemplateRenderer::getInstance()->display('@order/bill_items.html.twig', [
            'items' => self::getBilledItems($bill),
        ]);
    }


    /**
     * Order lines a bill bills, with their order, type, reference (links when they may be viewed),
     * entity, delivery status and bill status, escaped HTML
     *
     * @return list<array{order: string, type: string, reference: string, entity: string, delivery_state: string, bill_state: string}>
     */
    public static function getBilledItems(PluginOrderBill $bill): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $table  = PluginOrderOrder_Item::getTable();
        $orders = [];
        $rows   = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => [
                    'plugin_order_bills_id' => $bill->getID(),
                ] + getEntitiesRestrictCriteria($table, 'entities_id', $bill->getEntityID(), true),
                'ORDER' => ['plugin_order_orders_id', 'id'],
            ]) as $data
        ) {
            // Lines of a type of item the user may not view are left out
            $itemtype = (string) $data['itemtype'];
            if (!is_a($itemtype, CommonDBTM::class, true) || !$itemtype::canView()) {
                continue;
            }

            $orders_id = (int) $data['plugin_order_orders_id'];
            if (!isset($orders[$orders_id])) {
                $order = new PluginOrderOrder();
                $orders[$orders_id] = $order->getFromDB($orders_id)
                    ? ($order->can($orders_id, READ) ? $order->getLink() : htmlescape($order->getName()))
                    : '';
            }

            $reference = $itemtype === PluginOrderReferenceFree::class ? new PluginOrderReferenceFree() : new PluginOrderReference();
            $reference_html = '';
            if ($reference->getFromDB((int) $data['plugin_order_references_id'])) {
                $reference_html = $reference::canView() ? $reference->getLink() : htmlescape($reference->getName());
            }

            $rows[] = [
                'order'          => $orders[$orders_id],
                'type'           => htmlescape($itemtype::getTypeName(1)),
                'reference'      => $reference_html,
                'entity'         => htmlescape(Dropdown::getDropdownName('glpi_entities', $data['entities_id'])),
                'delivery_state' => htmlescape(Dropdown::getDropdownName('glpi_plugin_order_deliverystates', (int) $data['plugin_order_deliverystates_id'])),
                'bill_state'     => htmlescape(Dropdown::getDropdownName('glpi_plugin_order_billstates', (int) $data['plugin_order_billstates_id'])),
            ];
        }

        return $rows;
    }

    /**
     * Tab "Orders" of a bill: the lines of its order by reference, to bill them
     */
    public static function showOrdersItems(PluginOrderBill $bill)
    {
        $order = new PluginOrderOrder();
        $order->getFromDB($bill->fields['plugin_order_orders_id']);

        // Can write orders, and order is not already paid
        $canedit = $order->can($order->getID(), UPDATE)
            && !$order->isPaid()
            && !$order->isCanceled();

        // The actions of each group: their own dropdown, its ids are unique
        $order_item = new PluginOrderOrder_Item();
        $groups     = self::getOrderGroups($order);
        foreach ($groups as &$group) {
            $group['actions'] = $canedit ? $order_item->dropdownBillItemsActions($order->getID(), false) : '';
        }

        unset($group);

        TemplateRenderer::getInstance()->display('@order/bill_orders.html.twig', [
            'groups'    => $groups,
            'canedit'   => $canedit,
            'orders_id' => $order->getID(),
            'form_url'  => Toolbox::getItemTypeFormURL(self::class),
        ]);
    }


    /**
     * Lines of an order grouped by reference (catalog ones, then free ones), for the tab
     * "Orders" of a bill and the tab "Bills" of an order: the reference, its type and entity,
     * then each line with its model, bill and bill status, escaped HTML
     *
     * @return list<array{rand: int, type: string, entity: string, reference: string, lines: list<array<string, mixed>>}>
     */
    public static function getOrderGroups(PluginOrderOrder $order): array
    {
        $groups = [];
        foreach (['glpi_plugin_order_references', 'glpi_plugin_order_referencefrees'] as $table) {
            foreach (PluginOrderOrder_Item::queryBillsItems($order->getID(), $table) as $data_ref) {
                $groups[] = self::getOrderGroup($order, $data_ref, $table);
            }
        }

        return $groups;
    }


    /**
     * Lines of a reference of an order (see getOrderGroups())
     *
     * @param array  $data_ref the reference: id, name, itemtype
     * @param string $table    table of the reference (catalog or free)
     *
     * @return array{rand: int, type: string, entity: string, reference: string, lines: list<array<string, mixed>>}
     */
    public static function getOrderGroup(PluginOrderOrder $order, array $data_ref, string $table): array
    {
        $reference  = new PluginOrderReference();
        $order_item = new PluginOrderOrder_Item();
        $free       = $table === 'glpi_plugin_order_referencefrees';
        $item       = getItemForItemtype($data_ref['itemtype']);
        $lines      = [];

        foreach ($order_item->queryBills($order->getID(), $data_ref['id'], $table) as $data) {
            // Type and model of the item, for the catalog references only
            $type  = '';
            $model = '';
            if (!$free) {
                $type_class  = $data['itemtype'] . 'Type';
                $model_class = $data['itemtype'] . 'Model';
                if (class_exists($type_class)) {
                    $type = htmlescape(Dropdown::getDropdownName(getTableForItemType($type_class), (int) $data['types_id']));
                }

                if (class_exists($model_class)) {
                    $model = htmlescape(Dropdown::getDropdownName(getTableForItemType($model_class), (int) $data['models_id']));
                }
            }

            $bill_html = '';
            $line_bill = new self();
            if ($data['plugin_order_bills_id'] > 0 && $line_bill->getFromDB((int) $data['plugin_order_bills_id'])) {
                $bill_html = $line_bill->can($line_bill->getID(), READ)
                    ? $line_bill->getLink()
                    : htmlescape($line_bill->getName());
            }

            $lines[] = [
                'id'         => (int) $data['IDD'],
                'reference'  => $free ? htmlescape($data['name']) : $reference->getReceptionReferenceLink($data),
                'type'       => $type,
                'model'      => $model,
                'bill'       => $bill_html,
                'bill_state' => htmlescape(Dropdown::getDropdownName('glpi_plugin_order_billstates', (int) $data['plugin_order_billstates_id'])),
            ];
        }

        return [
            'rand'      => mt_rand(),
            'type'      => $item !== false ? htmlescape($item->getTypeName()) : htmlescape($data_ref['itemtype']),
            'entity'    => htmlescape(Dropdown::getDropdownName('glpi_entities', $order->getEntityID())),
            'reference' => $free ? htmlescape($data_ref['name']) : $reference->getReceptionReferenceLink($data_ref),
            'lines'     => $lines,
        ];
    }

    public function queryRef($ID, $table)
    {
        /** @var DBmysql $DB */
        global $DB;

        $criteria = [
            'SELECT' => [
                'glpi_plugin_order_orders_items.id AS IDD',
                'glpi_plugin_order_orders_items.plugin_order_references_id AS id',
                'ref.name',
                'ref.itemtype',
                'ref.manufacturers_id',
            ],
            'FROM' => 'glpi_plugin_order_orders_items',
            'INNER JOIN' => [
                $table . ' AS ref' => [
                    'ON' => [
                        'glpi_plugin_order_orders_items' => 'plugin_order_references_id',
                        'ref' => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_plugin_order_orders_items.plugin_order_orders_id' => $ID,
            ],
            'GROUPBY' => ['glpi_plugin_order_orders_items.plugin_order_references_id'],
            'ORDER' => ['ref.name'],
        ];

        if ($table == 'glpi_plugin_order_references') {
            $criteria['WHERE']['glpi_plugin_order_orders_items.itemtype'] = ['NOT LIKE', 'PluginOrderReferenceFree'];
        } else {
            $criteria['WHERE']['glpi_plugin_order_orders_items.itemtype'] = ['LIKE', 'PluginOrderReferenceFree'];
        }

        return $DB->request($criteria);
    }


    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();

        if (!$DB->tableExists($table)) {
            $migration->displayMessage('Installing ' . $table);

            $query = "CREATE TABLE IF NOT EXISTS `glpi_plugin_order_bills` (
                    `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
                    `name` varchar(255) DEFAULT '',
                    `number` varchar(255) DEFAULT '',
                    `billdate` timestamp NULL DEFAULT NULL,
                    `validationdate` timestamp NULL DEFAULT NULL,
                    `comment` text,
                    `plugin_order_billstates_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `value` decimal(20,6) NOT NULL DEFAULT '0.000000',
                    `plugin_order_billtypes_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `suppliers_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `plugin_order_orders_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `users_id_validation` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `entities_id` int {$default_key_sign} NOT NULL DEFAULT '0',
                    `is_recursive` int NOT NULL DEFAULT '0',
                    `notepad` text,
                    PRIMARY KEY (`id`)
                  ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        } else {
            if ($DB->fieldExists("glpi_plugin_order_orders_suppliers", "num_bill")) {
                //Migrate bills
                $bill  = new PluginOrderBill();
                $query = "SELECT * FROM `glpi_plugin_order_orders_suppliers`";
                foreach (getAllDataFromTable('glpi_plugin_order_orders_suppliers') as $data) {
                    if (
                        !is_null($data['num_bill'])
                        && $data['num_bill'] != ''
                        && !countElementsInTable(
                            'glpi_plugin_order_bills',
                            ['number' => $data['num_bill']],
                        )
                    ) {
                        //create new bill and link it to the order
                        $tmp['name']                   = $tmp['number'] = $data['num_bill'];

                        //Get supplier from the order
                        $tmp['suppliers_id']           = $data['suppliers_id'];

                        //Bill has the same entities_id and is_recrusive
                        $tmp['entities_id']            = $data['entities_id'];
                        $tmp['is_recursive']           = $data['is_recursive'];
                        //Link bill to order
                        $tmp['plugin_order_orders_id'] = $data['plugin_order_orders_id'];
                        //Create bill
                        $bills_id                      = $bill->add($tmp);

                        //All order items are now linked to this bill
                        $migration->addPostQuery(
                            $DB->buildUpdate(
                                'glpi_plugin_order_orders_items',
                                ['plugin_order_bills_id' => $bills_id],
                                ['plugin_order_orders_id' => $data['plugin_order_orders_id']],
                            ),
                        );
                    }
                }
            }

            if (!PluginOrderConfig::fieldHasType($table, "value", 'decimal(20,6)')) {
                $migration->changeField($table, "value", "value", "decimal(20,6) NOT NULL DEFAULT '0.000000'");
            }

            $migration->migrationOneTable($table);
        }

        $migration->dropField("glpi_plugin_order_orders_suppliers", "num_bill");
        $migration->migrationOneTable("glpi_plugin_order_orders_suppliers");
    }


    public static function uninstall()
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = self::getTable();
        foreach (["displaypreferences", "documents_items", "savedsearches", "logs"] as $t) {
            $item = getItemForTable('glpi_' . $t);
            $item->deleteByCriteria([
                'itemtype' => self::class,
            ]);
        }

        $DB->doQuery("DROP TABLE IF EXISTS`" . $table . "`");
    }


    /**
    * @return array|string
    */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$withtemplate) {
            switch ($item::class) {
                case 'PluginOrderOrder':
                    return self::createTabEntry(
                        self::getTypeName(),
                        0,
                        null,
                        self::getIcon(),
                    );
                case self::class:
                    $ong[1] = self::createTabEntry(
                        __("Orders", "order"),
                        0,
                        null,
                        'ti ti-receipt-2',
                    );
                    $ong[2] = self::createTabEntry(
                        _n("Associated item", "Associated items", 2),
                        0,
                        null,
                        'ti ti-clipboard-list',
                    );
                    return $ong;
            }
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof PluginOrderOrder) {
            $order_item = new PluginOrderOrder_Item();
            $order_item->showBillsItems($item);
        } elseif ($item instanceof self) {
            switch ($tabnum) {
                case 1:
                    self::showOrdersItems($item);
                    break;
                case 2:
                    self::showItems($item);
                    break;
            }
        }

        return true;
    }


    public static function getIcon()
    {
        return "ti ti-receipt";
    }
}
