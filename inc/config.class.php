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

use function Safe\preg_replace;

class PluginOrderConfig extends CommonDBTM
{
    public static string $rightname = 'config';

    public const CONFIG_NEVER   = 0;

    public const CONFIG_YES     = 1;

    public const CONFIG_ASK     = 2;


    public function __construct()
    {
        /** @var DBmysql $DB */
        global $DB;
        if ($DB->tableExists(self::getTable())) {
            $this->getFromDB(1);
        }
    }


    public static function canView(): bool
    {
        return Session::haveRight(Config::$rightname, READ);
    }


    public static function canCreate(): bool
    {
        return Session::haveRight(Config::$rightname, UPDATE);
    }


    public static function getConfig($update = false)
    {
        static $config = null;

        $config ??= new self();

        if ($update) {
            $config->getFromDB(1);
        }

        return $config;
    }


    public static function getTypeName($nb = 0)
    {
        return __s("Orders management", "order");
    }


    public static function getMenuContent()
    {
        $menu  = parent::getMenuContent();
        $menu['page']   = PluginOrderMenu::getSearchURL(false);
        $menu['links']['add']    = null;
        $menu['links']['search'] = null;
        $menu['links']['config'] = self::getFormURL(false);

        return $menu;
    }


    public function defineTabs($options = [])
    {
        $ong = [];
        $this->addStandardTab(self::class, $ong, $options);

        return $ong;
    }


    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof self) {
            return '';
        }

        return [
            1 => self::createTabEntry(__('General'), 0, null, 'ti ti-settings'),
            2 => self::createTabEntry(__('Default values'), 0, null, 'ti ti-forms'),
            3 => self::createTabEntry(__('Automatic actions when delivery', 'order'), 0, null, 'ti ti-truck-delivery'),
            4 => self::createTabEntry(__('Order lifecycle', 'order'), 0, null, 'ti ti-arrows-exchange'),
        ];
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof self) {
            $item->showConfigTab((int) $tabnum);
        }

        return true;
    }


    /**
     * The configuration, one form per tab (templates/config.html.twig)
     */
    public function showForm($ID, array $options = [])
    {
        $this->display(['id' => $ID]);

        return true;
    }


    /**
     * A tab of the configuration: its own form, which posts its fields only
     *
     * @param int $tabnum 1 general, 2 default values, 3 delivery, 4 order lifecycle
     */
    public function showConfigTab(int $tabnum): void
    {
        $this->getFromDB(1);

        TemplateRenderer::getInstance()->display('@order/config.html.twig', [
            'tab'                    => $tabnum,
            'config'                 => $this->fields,
            'form_path'              => self::getFormURL(),
            'canedit'                => self::canCreate(),
            'generate_assets_values' => [
                self::CONFIG_NEVER => __('No'),
                self::CONFIG_YES   => __('Yes'),
                self::CONFIG_ASK   => __('Asked', 'order'),
            ],
            'can_generate_asset'     => (bool) $this->canGenerateAsset(),
            'entities'               => $_SESSION['glpiactiveentities'] ?? 0,
        ]);
    }

    //----------------- Getters and setters -------------------//

    public function useValidation()
    {
        return $this->fields['use_validation'];
    }


    public function getDraftState()
    {
        return $this->fields['order_status_draft'];
    }


    public function getWaitingForApprovalState()
    {
        return $this->fields['order_status_waiting_approval'];
    }


    public function getApprovedState()
    {
        return $this->fields['order_status_approved'];
    }


    public function getPartiallyDeliveredState()
    {
        return $this->fields['order_status_partially_delivred'];
    }


    public function getDeliveredState()
    {
        return $this->fields['order_status_completly_delivered'];
    }


    public function getCanceledState()
    {
        return $this->fields['order_status_canceled'];
    }


    public function getPaidState()
    {
        return $this->fields['order_status_paid'];
    }

    public function isAccountSectionDisplayed()
    {

        return $this->fields['order_accountsection_display'];
    }

    public function isAccountSectionMandatory()
    {

        return $this->fields['order_accountsection_mandatory'];
    }

    public function isAnalyticNatureDisplayed()
    {

        return $this->fields['order_analyticnature_display'];
    }

    public function isAnalyticNatureMandatory()
    {

        return $this->fields['order_analyticnature_mandatory'];
    }

    public function isConfigured()
    {
        return ($this->fields['order_status_draft']
        && $this->fields['order_status_waiting_approval']
        && $this->fields['order_status_approved']
        && $this->fields['order_status_partially_delivred']
        && $this->fields['order_status_completly_delivered']
        && $this->fields['order_status_canceled']
        && $this->fields['order_status_paid']);
    }

    public function getDefaultTaxes()
    {
        return $this->fields['default_taxes'];
    }


    public function canGenerateAsset()
    {
        return $this->fields['generate_assets'];
    }


    public function canGenerateTicket()
    {
        return ($this->fields['tickettemplates_id_delivery'] > 0);
    }


    public function canAddLocation()
    {
        return $this->fields['add_location'];
    }


    public function canAddBillDetails()
    {
        return $this->fields['add_bill_details'];
    }


    public function canAddImmobilizationNumber()
    {
        return $this->fields['add_immobilization_number'];
    }


    public function getGeneratedAssetName()
    {
        return $this->fields['generated_name'];
    }


    public function getGeneratedAssetSerial()
    {
        return $this->fields['generated_serial'];
    }


    public function getGeneratedAssetState()
    {
        return $this->fields['default_asset_states_id'];
    }


    public function getGeneratedAssetOtherserial()
    {
        return $this->fields['generated_otherserial'];
    }


    public function canUseSupplierSatisfaction()
    {
        return $this->fields['use_supplier_satisfaction'];
    }


    public function canUseSupplierInformations()
    {
        return $this->fields['use_supplier_informations'];
    }


    public function canGenerateOrderPDF()
    {
        return $this->fields['generate_order_pdf'];
    }


    public function canCopyDocuments()
    {
        return $this->fields['copy_documents'];
    }


    public function getShouldBeDevileredColor()
    {
        return $this->fields['shoudbedelivered_color'];
    }


    public function getDefaultDocumentCategory()
    {
        return $this->fields['documentcategories_id'];
    }


    public function getDefaultAuthorGroup()
    {
        return $this->fields['groups_id_author'];
    }


    public function getDefaultRecipientGroup()
    {
        return $this->fields['groups_id_recipient'];
    }


    public function getDefaultRecipient()
    {
        return $this->fields['users_id_recipient'];
    }


    public function canHideInactiveBudgets()
    {
        return $this->fields['hide_inactive_budgets'];
    }

    public function useFreeReference()
    {
        return $this->fields['use_free_reference'];
    }

    public function canRenameDocuments()
    {
        return $this->fields['rename_documents'];
    }


    //----------------- Install & uninstall -------------------//

    /**
     * Tell whether a column already has the expected SQL type, so that an upgrade does
     * not replay a type change: every CHANGE rebuilds the whole table.
     *
     * @param string $table Table name
     * @param string $field Column name
     * @param string $type  Expected type, as reported by SHOW COLUMNS (ie. "decimal(20,6)", "int unsigned")
     *
     * @return bool true when the column is missing or already has this type
     */
    public static function fieldHasType(string $table, string $field, string $type): bool
    {
        /** @var DBmysql $DB */
        global $DB;

        $column = $DB->getField($table, $field, false);
        if ($column === null) {
            return true;
        }

        // MySQL 5.7 and MariaDB report an integer display width ("int(10) unsigned"), MySQL 8 does not
        $current = preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', strtolower((string) $column['Type']));

        return $current === strtolower($type);
    }

    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table  = self::getTable();
        $config = new self();

        //This class is available since version 1.3.0
        if (
            !$DB->tableExists($table)
            && !$DB->tableExists("glpi_plugin_order_config")
        ) {
            $migration->displayMessage('Installing ' . $table);

            //Install
            $query = "CREATE TABLE `{$table}` (
                        `id` int {$default_key_sign} NOT NULL auto_increment,
                        `use_validation` tinyint NOT NULL default '0',
                        `use_supplier_satisfaction` tinyint NOT NULL default '0',
                        `use_supplier_informations` tinyint NOT NULL default '0',
                        `use_supplier_infos` tinyint NOT NULL default '1',
                        `generate_order_pdf` tinyint NOT NULL default '0',
                        `copy_documents` tinyint NOT NULL default '0',
                        `default_taxes` int NOT NULL default '0',
                        `generate_assets` int NOT NULL default '0',
                        `generated_name` varchar(255) default NULL,
                        `generated_serial` varchar(255) default NULL,
                        `generated_otherserial` varchar(255) default NULL,
                        `default_asset_states_id` int {$default_key_sign} NOT NULL default '0',
                        `tickettemplates_id_delivery` int {$default_key_sign} NOT NULL default '0',
                        `order_status_draft` int NOT NULL default '1',
                        `order_status_waiting_approval` int NOT NULL default '2',
                        `order_status_approved` int NOT NULL default '3',
                        `order_status_partially_delivred` int NOT NULL default '4',
                        `order_status_completly_delivered` int NOT NULL default '5',
                        `order_status_canceled` int NOT NULL default '6',
                        `order_status_paid` int NOT NULL default '7',
                        `order_analyticnature_display` int NOT NULL default '0',
                        `order_analyticnature_mandatory` int NOT NULL default '0',
                        `order_accountsection_display` int NOT NULL default '0',
                        `order_accountsection_mandatory` int NOT NULL default '0',
                        `shoudbedelivered_color` char(20) default '#ff5555',
                        `documentcategories_id` int {$default_key_sign} NOT NULL default '0',
                        `groups_id_author` int {$default_key_sign} NOT NULL default '0',
                        `groups_id_recipient` int {$default_key_sign} NOT NULL default '0',
                        `users_id_recipient` int {$default_key_sign} NOT NULL default '0',
                        `add_location` tinyint NOT NULL default '0',
                        `add_bill_details` tinyint NOT NULL default '0',
                        `add_immobilization_number` tinyint NOT NULL default '0',
                        `hide_inactive_budgets` tinyint NOT NULL default '0',
                        `rename_documents` tinyint NOT NULL default '0',
                        `transmit_budget_change` tinyint NOT NULL default '0',
                        `use_free_reference` tinyint NOT NULL default '0',
                        PRIMARY KEY  (`id`)
                     ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);

            $tobefilled = "TOBEFILLED";
            $config->add([
                'id'                          => 1,
                'use_validation'              => 0,
                'default_taxes'               => 0,
                'generate_assets'             => 0,
                'generated_name'              => $tobefilled,
                'generated_serial'            => $tobefilled,
                'generated_otherserial'       => $tobefilled,
                'default_asset_states_id'     => 0,
                'generated_title'             => $tobefilled,
                'generated_content'           => $tobefilled,
                'default_ticketcategories_id' => 0,
                'shoudbedelivered_color'      => '#ff5555',
            ]);
        } else {
            //Upgrade
            $migration->displayMessage('Upgrading ' . $table);

            //1.2.0
            $migration->renameTable("glpi_plugin_order_config", $table);

            if (!countElementsInTable("glpi_plugin_order_configs")) {
                $migration->insertInTable(
                    'glpi_plugin_order_configs',
                    [
                        'id'                          => 1,
                        'use_validation'              => 0,
                        'default_taxes'               => 0,
                    ],
                );
            }

            $migration->changeField($table, "ID", "id", sprintf('int %s NOT NULL auto_increment', $default_key_sign));

            //1.3.0
            $migration->addField($table, "generate_assets", "tinyint NOT NULL default '0'");
            $migration->addField($table, "generated_name", "varchar(255) default NULL");
            $migration->addField($table, "generated_serial", "varchar(255) default NULL");
            $migration->addField($table, "generated_otherserial", "varchar(255) default NULL");
            $migration->addField($table, "default_asset_entities_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "default_asset_states_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "generated_title", "varchar(255) default NULL");
            $migration->addField($table, "generated_content", "text");
            $migration->addField($table, "default_ticketcategories_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "use_supplier_satisfaction", "tinyint NOT NULL default '0'");
            $migration->addField($table, "generate_order_pdf", "tinyint NOT NULL default '0'");
            $migration->addField($table, "use_supplier_informations", "tinyint NOT NULL default '1'");
            $migration->addField($table, "shoudbedelivered_color", "char(20) default '#ff5555'");
            $migration->addField($table, "copy_documents", "tinyint NOT NULL DEFAULT '0'");
            $migration->addField($table, "documentcategories_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "groups_id_author", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "groups_id_recipient", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "users_id_recipient", sprintf("int %s NOT NULL default '0'", $default_key_sign));

            $migration->changeField(
                $table,
                "default_ticketcategories_id",
                "default_itilcategories_id",
                sprintf("int %s NOT NULL default '0'", $default_key_sign),
            );

            //1.9.0
            $migration->addField($table, "add_location", "TINYINT NOT NULL DEFAULT '0'");
            $migration->addField($table, "add_bill_details", "TINYINT NOT NULL DEFAULT '0'");

            $config = new self();
            $config->getFromDB(1);

            $migration->addField($table, "tickettemplates_id_delivery", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->migrationOneTable($table);

            $migration->dropField($table, "generated_title");
            $migration->dropField($table, "generated_content");
            $migration->dropField($table, "default_itilcategories_id");

            $migration->addField($table, "hide_inactive_budgets", "bool");
            $migration->addField($table, "rename_documents", "bool");

            //0.85+1.2
            $migration->addField($table, "transmit_budget_change", "bool");

            $migration->migrationOneTable($table);

            //version 2.0.1
            $migration->addField($table, "use_free_reference", "bool");
        }

        $migration->displayMessage("Add default order state workflow");
        $new_states = [
            'order_status_draft'               => '1',
            'order_status_waiting_approval'    => '2',
            'order_status_approved'            => '3',
            'order_status_partially_delivred'  => '4',
            'order_status_completly_delivered' => '5',
            'order_status_canceled'            => '6',
            'order_status_paid'                => '7',
        ];

        foreach ($new_states as $field => $value) {
            $migration->addField($table, $field, sprintf("int NOT NULL default '%s'", $value), ['update' => $value]);
        }

        if (!$DB->fieldExists($table, 'order_analyticnature_display')) {
            $migration->addField($table, 'order_analyticnature_display', 'integer');
        }

        if (!$DB->fieldExists($table, 'order_accountsection_display')) {
            $migration->addField($table, 'order_accountsection_display', 'integer');
        }

        if (!$DB->fieldExists($table, 'order_analyticnature_mandatory')) {
            $migration->addField($table, 'order_analyticnature_mandatory', 'integer');
        }

        if (!$DB->fieldExists($table, 'order_accountsection_mandatory')) {
            $migration->addField($table, 'order_accountsection_mandatory', 'integer');
        }

        if (!$DB->fieldExists($table, 'add_immobilization_number')) {
            $migration->addField($table, "add_immobilization_number", "TINYINT NOT NULL DEFAULT '0'");
        }

        $migration->migrationOneTable($table);
    }


    public static function uninstall()
    {
        /** @var DBmysql $DB */
        global $DB;

        //Old table
        $DB->doQuery("DROP TABLE IF EXISTS `glpi_plugin_order_config`");

        //New table
        $DB->doQuery("DROP TABLE IF EXISTS `" . self::getTable() . "`");
    }


    public function rawSearchOptions()
    {
        return [[
            'id'            => '2',
            'table'         => $this->getTable(),
            'field'         => 'generated_name',
            'name'          => __s('Default name', 'order'),
            'autocomplete'  => true,
        ], [
            'id'            => '3',
            'table'         => $this->getTable(),
            'field'         => 'generated_serial',
            'name'          => __s('Default serial number', 'order'),
            'autocomplete'  => true,
        ], [
            'id'            => '4',
            'table'         => $this->getTable(),
            'field'         => 'generated_otherserial',
            'name'          => __s('Default inventory number', 'order'),
            'autocomplete'  => true,
        ]];
    }
}
