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

class PluginOrderReference_Supplier extends CommonDBChild // phpcs:ignore
{
    public static string $rightname = 'plugin_order_reference';

    public static string $itemtype  = 'PluginOrderReference';

    public static string $items_id  = 'plugin_order_references_id';

    public bool $dohistory        = true;


    public static function getTypeName($nb = 0)
    {
        return __s("Supplier for the reference", "order");
    }

    protected function computeFriendlyName()
    {
        $ref = new PluginOrderReference();
        $ref->getFromDB($this->fields['plugin_order_references_id']);
        return sprintf(__s('Supplier for the reference "%1$s"'), $ref->getName());
    }


    public function getFromDBByReference($plugin_order_references_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = self::getTable();
        $criteria = [
            'FROM' => $table,
            'WHERE' => [
                'plugin_order_references_id' => $plugin_order_references_id,
            ],
        ];
        $result = $DB->request($criteria);

        if (count($result) !== 1) {
            return false;
        }

        $this->fields = $result->current();
        return is_array($this->fields) && count($this->fields);
    }

    public function rawSearchOptions()
    {
        return [[
            'id'            => 'common',
            'name'          => __s('Supplier for the reference', 'order'),
        ], [
            'id'            => 1,
            'table'         => self::getTable(),
            'field'         => 'reference_code',
            'name'          => __s("Manufacturer's product reference", 'order'),
            'datatype'      => 'text',
            'autocomplete'  => true,
        ], [
            'id'            => 2,
            'table'         => self::getTable(),
            'field'         => 'price_taxfree',
            'name'          => __s('Unit price tax free', 'order'),
            'datatype'      => 'decimal',
        ], [
            'id'            => 3,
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


    public function prepareInputForAdd($input)
    {
        // Not attached to reference -> not added
        if (
            !isset($input['plugin_order_references_id'])
            || $input['plugin_order_references_id'] <= 0
        ) {
            return false;
        }

        return $input;
    }


    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addDefaultFormTab($ong);
        $this->addStandardTab('Document_Item', $ong, $options);
        $this->addStandardTab('Log', $ong, $options);
        return $ong;
    }

    /**
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item::class === self::class) {
            return [1 => self::createTabEntry(__("Main"), 0, null, self::getIcon())];
        }

        if ($item instanceof PluginOrderReference) {
            return self::createTabEntry(
                __("Supplier Detail", "order"),
                0,
                null,
                self::getIcon(),
            );
        }

        return '';
    }

    public static function getIcon()
    {
        return 'ti ti-trolley';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $reference_supplier = new self();
        if ($item instanceof PluginOrderReference) {
            if ($item->can($item->getID(), UPDATE)) {
                $reference_supplier->showForm(0, ['plugin_order_references_id' => $item->getID()]);
            }

            $reference_supplier->showReferenceManufacturers($item->getID());
        }

        return true;
    }


    /**
     * Supplier of a product reference: the supplier (chosen among those not linked yet for a new
     * one), its product reference and unit price (templates/reference_supplier_form.html.twig)
     */
    public function showForm($ID, $options = [])
    {
        /** @var DBmysql $DB */
        global $DB;

        $references_id = (int) ($options['plugin_order_references_id'] ?? -1);

        $this->initForm($ID, $options);
        $reference = new PluginOrderReference();
        $reference->getFromDB($references_id);

        // A new supplier: those of the reference are left out of the list
        $used          = [];
        $supplier_html = null;
        if ($ID > 0) {
            $supplier      = new Supplier();
            $supplier_html = $supplier->getFromDB($this->fields['suppliers_id']) && $supplier->can($supplier->getID(), READ)
                ? $supplier->getLink()
                : htmlescape(Dropdown::getDropdownName('glpi_suppliers', $this->fields['suppliers_id']));
        } else {
            foreach (
                $DB->request([
                    'SELECT' => 'suppliers_id',
                    'FROM'   => self::getTable(),
                    'WHERE'  => ['plugin_order_references_id' => $references_id],
                ]) as $data
            ) {
                $used[] = (int) $data['suppliers_id'];
            }
        }

        $options['candel']      = false;
        $options['entities_id'] = $reference->getEntityID();

        TemplateRenderer::getInstance()->display('@order/reference_supplier_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'references_id' => $references_id,
            'is_recursive'  => (int) $reference->isRecursive(),
            'entities_id'   => $reference->getEntityID(),
            'supplier_html' => $supplier_html,
            'used'          => $used,
            'number_step'   => PLUGIN_ORDER_NUMBER_STEP,
        ]);

        return true;
    }


    /**
     * Tab "Supplier Detail" of a product reference: its suppliers, which may be deleted
     * (templates/reference_supplier_list.html.twig)
     */
    public function showReferenceManufacturers($ID)
    {
        /** @var DBmysql $DB */
        global $DB;

        $ref = new PluginOrderReference();
        $ref->getFromDB($ID);

        Session::initNavigateListItems(
            static::class,
            __("Product reference", "order") . " = " . $ref->fields["name"],
        );

        $link = Toolbox::getItemTypeFormURL(static::class);
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => [
                    'plugin_order_references_id' => $ID,
                ] + getEntitiesRestrictCriteria(
                    self::getTable(),
                    "entities_id",
                    $ref->fields['entities_id'],
                    $ref->fields['is_recursive'],
                ),
            ]) as $data
        ) {
            Session::addToNavigateListItems(static::class, (int) $data['id']);
            $rows[] = [
                'id'             => (int) $data['id'],
                'url'            => $link . '?id=' . $data['id'] . '&plugin_order_references_id=' . $ID,
                'supplier'       => Dropdown::getDropdownName('glpi_suppliers', (int) $data['suppliers_id']),
                'reference_code' => (string) $data['reference_code'],
                'price_taxfree'  => Html::formatNumber((float) $data['price_taxfree']),
            ];
        }

        TemplateRenderer::getInstance()->display('@order/reference_supplier_list.html.twig', [
            'rows'          => $rows,
            'references_id' => (int) $ID,
            'candelete'     => $ref->can($ID, DELETE),
            'form_url'      => $link,
            'rand'          => mt_rand(),
        ]);
    }

    public function getReferenceCodeByReferenceAndSupplier($plugin_order_references_id, $suppliers_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = self::getTable();
        $criteria = [
            'SELECT' => 'reference_code',
            'FROM' => $table,
            'WHERE' => [
                'plugin_order_references_id' => $plugin_order_references_id,
                'suppliers_id' => $suppliers_id,
            ],
        ];
        $result = $DB->request($criteria);

        if (count($result) > 0) {
            $row = $result->current();
            return $row["reference_code"];
        }

        return 0;
    }


    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();
        if (!$DB->tableExists($table) && !$DB->tableExists("glpi_plugin_order_references_manufacturers")) {
            $migration->displayMessage('Installing ' . $table);

            $query = "CREATE TABLE IF NOT EXISTS `glpi_plugin_order_references_suppliers` (
                     `id` int {$default_key_sign} NOT NULL auto_increment,
                     `entities_id` int {$default_key_sign} NOT NULL default '0',
                     `is_recursive` tinyint NOT NULL default '0',
                     `plugin_order_references_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_references (id)',
                     `suppliers_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)',
                     `price_taxfree` decimal(20,6) NOT NULL DEFAULT '0.000000',
                     `reference_code` varchar(255) default NULL,
                     PRIMARY KEY  (`id`),
                     KEY `entities_id` (`entities_id`),
                     KEY `plugin_order_references_id` (`plugin_order_references_id`),
                     KEY `suppliers_id` (`suppliers_id`)
                  ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        } else {
            $migration->displayMessage('Upgrading ' . $table);

            //1.1.0
            if ($DB->tableExists("glpi_plugin_order_references_manufacturers")) {
                $migration->addField(
                    "glpi_plugin_order_references_manufacturers",
                    "reference_code",
                    "varchar(255) NOT NULL default ''",
                );
                $migration->migrationOneTable("glpi_plugin_order_references_manufacturers");
            }

            //The 1.5.0 entity forwarding below only applies to a database older than 1.5.0: a
            //pre-1.2.0 table, or a 1.2.0 to 1.4.x one (told by the order lines, installed before)
            $before_1_5_0 = $DB->tableExists("glpi_plugin_order_references_manufacturers")
                || PluginOrderOrder_Item::$upgraded_from_before_1_5_0;

            //1.2.0
            $migration->renameTable("glpi_plugin_order_references_manufacturers", $table);
            $migration->addField($table, "is_recursive", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addKey($table, "suppliers_id");
            $migration->addKey($table, "plugin_order_references_id");
            $migration->changeField(
                $table,
                "ID",
                "id",
                sprintf('int %s NOT NULL auto_increment', $default_key_sign),
            );
            $migration->changeField(
                $table,
                "FK_entities",
                "entities_id",
                sprintf("int %s NOT NULL default '0'", $default_key_sign),
            );
            $migration->changeField(
                $table,
                "FK_reference",
                "plugin_order_references_id",
                sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_references (id)'", $default_key_sign),
            );
            $migration->changeField(
                $table,
                "FK_enterprise",
                "suppliers_id",
                sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)'", $default_key_sign),
            );
            if (!PluginOrderConfig::fieldHasType($table, "reference_code", 'varchar(255)')) {
                $migration->changeField($table, "reference_code", "reference_code", "varchar(255) default NULL");
            }

            if (!PluginOrderConfig::fieldHasType($table, "price_taxfree", 'decimal(20,6)')) {
                $migration->changeField($table, "price_taxfree", "price_taxfree", "decimal(20,6) NOT NULL DEFAULT '0.000000'");
            }

            $migration->migrationOneTable($table);

            //1.5.0, replayed on every upgrade otherwise (one query per reference)
            if ($before_1_5_0) {
                $query = [
                    'SELECT' => [
                        'entities_id',
                        'is_recursive',
                        'id',
                    ],
                    'FROM' => 'glpi_plugin_order_references',
                ];
                foreach ($DB->request($query) as $data) {
                    $migration->addPostQuery(
                        $DB->buildUpdate(
                            'glpi_plugin_order_references_suppliers',
                            [
                                'entities_id' => $data['entities_id'],
                                'is_recursive' => $data['is_recursive'],
                            ],
                            ['plugin_order_references_id' => $data['id']],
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
        $DB->doQuery("DROP TABLE IF EXISTS `glpi_plugin_order_references_manufacturers`");

        //Current table name
        $DB->doQuery("DROP TABLE IF EXISTS  `" . self::getTable() . "`");
    }


    /**
     * Product references of a supplier, on the supplier, paginated
     * (templates/supplier_references.html.twig)
     */
    public static function showReferencesFromSupplier($ID)
    {
        /** @var DBmysql $DB */
        global $DB;

        $start = isset($_POST["start"]) ? (int) $_POST["start"] : 0;

        $criteria = [
            'SELECT' => [
                'gr.id',
                'gr.manufacturers_id',
                'gr.entities_id',
                'gr.itemtype',
                'gr.name',
                'grm.price_taxfree',
                'grm.reference_code',
            ],
            'FROM' => 'glpi_plugin_order_references_suppliers AS grm',
            'INNER JOIN' => [
                'glpi_plugin_order_references AS gr' => [
                    'ON' => [
                        'grm' => 'plugin_order_references_id',
                        'gr' => 'id',
                    ],
                ],
            ],
            'WHERE' => [
                'grm.suppliers_id' => $ID,
            ] + getEntitiesRestrictCriteria("gr", '', '', false, true),
        ];

        $nb    = count($DB->request($criteria));
        $rows  = [];
        $pager = '';
        if ($nb !== 0) {
            $reference = new PluginOrderReference();
            foreach ($DB->request($criteria + ['START' => $start, 'LIMIT' => (int) $_SESSION['glpilist_limit']]) as $data) {
                $item   = getItemForItemtype($data['itemtype']);
                $rows[] = [
                    'entity'         => Dropdown::getDropdownName('glpi_entities', (int) $data['entities_id']),
                    'manufacturer'   => Dropdown::getDropdownName('glpi_manufacturers', (int) $data['manufacturers_id']),
                    'reference'      => $reference->getReceptionReferenceLink($data),
                    'itemtype'       => $item !== false ? $item->getTypeName(1) : (string) $data['itemtype'],
                    'reference_code' => (string) $data['reference_code'],
                    'price_taxfree'  => Html::formatNumber((float) $data['price_taxfree']),
                ];
            }

            // Its title is the one of the card
            $pager = Html::printAjaxPager('', $start, $nb, '', false);
        }

        TemplateRenderer::getInstance()->display('@order/supplier_references.html.twig', [
            'rows'  => $rows,
            'pager' => $pager,
        ]);
    }
}
