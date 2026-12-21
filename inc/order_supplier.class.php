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

class PluginOrderOrder_Supplier extends CommonDBChild // phpcs:ignore
{
    public static string $rightname = 'plugin_order_order';

    public static string $itemtype  = 'PluginOrderOrder';

    public static string $items_id  = 'plugin_order_orders_id';

    public bool $dohistory        = true;


    public static function getTypeName($nb = 0)
    {
        return __s("Supplier Detail", "order");
    }

    public static function getIcon()
    {
        return 'ti ti-trolley';
    }

    public function rawSearchOptions()
    {
        return [[
            'id'            => 'common',
            'name'          => __s('Supplier Detail', 'order'),
        ], [
            'id'            => 1,
            'table'         => self::getTable(),
            'field'         => 'num_quote',
            'name'          => __s('Quote number', 'order'),
            'datatype'      => 'text',
            'autocomplete'  => true,
        ], [
            'id'            => 2,
            'table'         => self::getTable(),
            'field'         => 'num_order',
            'name'          => __s('Order number'),
            'datatype'      => 'text',
            'autocomplete'  => true,
        ], [
            'id'            => 4,
            'table'         => 'glpi_suppliers',
            'field'         => 'name',
            'name'          => __s('Supplier'),
            'datatype'      => 'itemlink',
            'itemlink_type' => 'Supplier',
            'forcegroupby'  => true,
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
        ]];
    }


    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addStandardTab('PluginOrderOrder_Supplier', $ong, $options);

        return $ong;
    }


    public function prepareInputForAdd($input)
    {
        // Not attached to reference -> not added
        if (!isset($input['plugin_order_orders_id']) || $input['plugin_order_orders_id'] <= 0) {
            return false;
        }

        return $input;
    }


    public function getFromDBByOrder($plugin_order_orders_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $criteria = [
            'FROM' => self::getTable(),
            'WHERE' => [
                'plugin_order_orders_id' => $plugin_order_orders_id,
            ],
        ];
        $result = $DB->request($criteria);

        if (count($result) === 0) {
            return false;
        }

        $this->fields = $result->current();
        return is_array($this->fields) && count($this->fields);
    }


    /**
     * Supplier detail of an order: its supplier (the one of the order), its quote and order
     * numbers (templates/order_supplier_form.html.twig)
     */
    public function showForm($ID, $options = [])
    {
        $orders_id = (int) ($options['plugin_order_orders_id'] ?? -1);

        $this->initForm($ID, $options);
        $order = new PluginOrderOrder();
        $order->getFromDB($orders_id);

        $suppliers_id = (int) ($ID > 0 ? $this->fields['suppliers_id'] : ($order->fields['suppliers_id'] ?? 0));
        $supplier     = new Supplier();
        $supplier_html = $supplier->getFromDB($suppliers_id) && $supplier->can($suppliers_id, READ)
            ? $supplier->getLink()
            : htmlescape(Dropdown::getDropdownName('glpi_suppliers', $suppliers_id));

        $options['candel']      = false;
        $options['entities_id'] = $order->getEntityID();

        TemplateRenderer::getInstance()->display('@order/order_supplier_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'orders_id'     => $orders_id,
            'is_recursive'  => (int) $order->isRecursive(),
            'suppliers_id'  => $suppliers_id,
            'supplier_html' => $supplier_html,
        ]);

        return true;
    }


    /**
     * Tab "Supplier Detail" of an order: its supplier details, which may be deleted
     * (templates/order_supplier_list.html.twig)
     */
    public static function showOrderSupplierInfos($ID)
    {
        $order = new PluginOrderOrder();
        $order->getFromDB($ID);

        Session::initNavigateListItems(
            self::class,
            __("Order", "order") . " = " . $order->fields["name"],
        );

        $link = Toolbox::getItemTypeFormURL(self::class);
        $rows = [];
        foreach (getAllDataFromTable(self::getTable(), ['plugin_order_orders_id' => $ID]) as $cur) {
            Session::addToNavigateListItems(self::class, $cur['id']);
            $rows[] = [
                'id'        => (int) $cur['id'],
                'url'       => $link . '?id=' . $cur['id'] . '&plugin_order_orders_id=' . $ID,
                'supplier'  => Dropdown::getDropdownName('glpi_suppliers', $cur['suppliers_id']),
                'num_quote' => (string) $cur['num_quote'],
                'num_order' => (string) $cur['num_order'],
            ];
        }

        TemplateRenderer::getInstance()->display('@order/order_supplier_list.html.twig', [
            'rows'      => $rows,
            'orders_id' => (int) $ID,
            'candelete' => $order->can($ID, UPDATE) && self::canDelete(),
            'form_url'  => $link,
            'rand'      => mt_rand(),
        ]);
    }


    /**
     * Delivered items of the orders of a supplier, by entity and delivery status, on the
     * supplier (templates/supplier_deliveries.html.twig)
     */
    public static function showDeliveries($suppliers_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $criteria = [
            'SELECT' => [
                'COUNT' => 'glpi_plugin_order_orders_items.plugin_order_references_id AS ref',
                'glpi_plugin_order_orders_items.plugin_order_deliverystates_id AS sid',
                'glpi_plugin_order_orders.entities_id',
            ],
            'FROM' => 'glpi_plugin_order_orders_items',
            'LEFT JOIN' => [
                'glpi_plugin_order_orders' => [
                    'ON' => [
                        'glpi_plugin_order_orders' => 'id',
                        'glpi_plugin_order_orders_items' => 'plugin_order_orders_id',
                    ],
                ],
            ],
            'WHERE' => [
                'glpi_plugin_order_orders.suppliers_id' => $suppliers_id,
                'glpi_plugin_order_orders_items.states_id' => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
            ] + getEntitiesRestrictCriteria("glpi_plugin_order_orders", '', '', false, true),
            'GROUPBY' => [
                'glpi_plugin_order_orders.entities_id',
                'glpi_plugin_order_orders_items.plugin_order_deliverystates_id',
            ],
        ];

        $rows = [];
        foreach ($DB->request($criteria) as $data) {
            $rows[] = [
                'entity' => Dropdown::getDropdownName('glpi_entities', $data['entities_id']),
                'state'  => $data['sid'] > 0
                    ? Dropdown::getDropdownName('glpi_plugin_order_deliverystates', $data['sid'])
                    : __('No specified status', 'order'),
                'count'  => (int) $data['ref'],
            ];
        }

        TemplateRenderer::getInstance()->display('@order/supplier_deliveries.html.twig', [
            'rows' => $rows,
        ]);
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
            if (!$DB->tableExists("glpi_plugin_order_suppliers")) {
                $migration->displayMessage('Installing ' . $table);

                //install
                $query = "CREATE TABLE IF NOT EXISTS `glpi_plugin_order_orders_suppliers` (
                     `id` int {$default_key_sign} NOT NULL auto_increment,
                     `entities_id` int {$default_key_sign} NOT NULL default '0',
                     `is_recursive` tinyint NOT NULL default '0',
                     `plugin_order_orders_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_orders (id)',
                     `suppliers_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)',
                     `num_quote` varchar(255) default NULL,
                     `num_order` varchar(255) default NULL,
                     `num_bill` varchar(255) default NULL,
                     PRIMARY KEY  (`id`),
                     KEY `plugin_order_orders_id` (`plugin_order_orders_id`),
                     KEY `entities_id` (`entities_id`),
                     KEY `suppliers_id` (`suppliers_id`)
                  ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
                $DB->doQuery($query);
            } else {
                //Upgrade
                $migration->displayMessage('Upgrading ' . $table);

                //1.2.0
                $migration->renameTable("glpi_plugin_order_suppliers", $table);

                $migration->addField($table, "entities_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
                $migration->addField($table, "is_recursive", "tinyint NOT NULL default '0'");
                $migration->addField(
                    $table,
                    "suppliers_id",
                    sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)'", $default_key_sign),
                );
                $migration->changeField($table, "ID", "id", sprintf('int %s NOT NULL auto_increment', $default_key_sign));
                $migration->changeField(
                    $table,
                    "FK_order",
                    "plugin_order_orders_id",
                    sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_orders (id)'", $default_key_sign),
                );
                $migration->changeField(
                    $table,
                    "numquote",
                    "num_quote",
                    "varchar(255) default NULL",
                );
                $migration->changeField(
                    $table,
                    "numbill",
                    "num_bill",
                    "varchar(255) default NULL",
                );
                $migration->changeField(
                    $table,
                    "numorder",
                    "num_order",
                    "varchar(255) default NULL",
                );
                $migration->addKey($table, "plugin_order_orders_id");
                $migration->addKey($table, "suppliers_id");
                $migration->migrationOneTable($table);

                //1.5.0
                $query = [
                    'SELECT' => [
                        'suppliers_id',
                        'entities_id',
                        'is_recursive',
                        'id',
                    ],
                    'FROM' => 'glpi_plugin_order_orders',
                ];
                foreach ($DB->request($query) as $data) {
                    $migration->addPostQuery(
                        $DB->buildUpdate(
                            'glpi_plugin_order_orders_suppliers',
                            ['suppliers_id' => $data['suppliers_id']],
                            ['plugin_order_orders_id' => $data['id']],
                        ),
                    );

                    $migration->addPostQuery(
                        $DB->buildUpdate(
                            'glpi_plugin_order_orders_suppliers',
                            [
                                'entities_id' => $data['entities_id'],
                                'is_recursive' => $data['is_recursive'],
                            ],
                            ['plugin_order_orders_id' => $data['id']],
                        ),
                    );
                }
            }
        }
    }


    public static function uninstall()
    {
        /** @var DBmysql $DB */
        global $DB;

        //Old table name
        $DB->doQuery("DROP TABLE IF EXISTS `glpi_plugin_order_detail`");

        //Current table name
        $DB->doQuery("DROP TABLE IF EXISTS `" . self::getTable() . "`");
    }


    /**
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Supplier) {
            return [1 => self::createTabEntry(__("Orders", "order"), 0, null, PluginOrderOrder::getIcon())];
        }

        if ($item instanceof PluginOrderOrder) {
            $config = PluginOrderConfig::getConfig();
            if ($config->canUseSupplierInformations() && $item->fields['suppliers_id']) {
                return self::createTabEntry(
                    __("Supplier Detail", "order"),
                    0,
                    null,
                    self::getIcon(),
                );
            }
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Supplier) {
            PluginOrderReference_Supplier::showReferencesFromSupplier($item->getField('id'));
            self::showDeliveries($item->getField('id'));
            PluginOrderSurveySupplier::showGlobalNotation($item->getField('id'));
        } elseif ($item instanceof PluginOrderOrder) {
            $order_supplier = new self();
            if ($item->can($item->getID(), READ)) {
                self::showOrderSupplierInfos($item->getID());
                $order_supplier->showForm(-1, ['plugin_order_orders_id' => $item->getID()]);
            }
        }

        return true;
    }
}
