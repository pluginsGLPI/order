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
use Glpi\DBAL\QueryExpression;

class PluginOrderSurveySupplier extends CommonDBChild
{
    public static string $rightname = 'plugin_order_order';

    public static string $itemtype  = 'PluginOrderOrder';

    public static string $items_id  = 'plugin_order_orders_id';

    /** Fields of the questions of the survey, see getQuestions() */
    public const QUESTIONS = ['answer1', 'answer2', 'answer3', 'answer4', 'answer5'];


    public static function getTypeName($nb = 0)
    {
        return __s("Supplier quality", "order");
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

        $table = self::getTable();
        $criteria = [
            'FROM' => $table,
            'WHERE' => ['plugin_order_orders_id' => $plugin_order_orders_id],
        ];

        $iterator = $DB->request($criteria);
        if (count($iterator) !== 1) {
            return false;
        }

        $this->fields = $iterator->current();
        return is_array($this->fields) && count($this->fields);
    }


    /**
     * Star rating of a question of the survey, 0 to 5: the rating component of the core
     *
     * @param string $field answer1 to answer5
     */
    public function addNotation($field, $value)
    {
        echo self::getNotationInput((string) $field, (int) $value);
    }


    /**
     * HTML of the star rating of a question of the survey (components/form/rating.html.twig)
     */
    public static function getNotationInput(string $field, int $value): string
    {
        return TemplateRenderer::getInstance()->render('components/form/rating.html.twig', [
            'field_id'   => $field . mt_rand(),
            'field_name' => $field,
            'value'      => $value,
            'max'        => 5,
            'readonly'   => false,
        ]);
    }

    public function getTotalNotation($plugin_order_orders_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $table = self::getTable();
        $criteria = [
            'SELECT' => [new QueryExpression('(answer1 + answer2 + answer3 + answer4 + answer5) AS total')],
            'FROM' => $table,
            'WHERE' => ['plugin_order_orders_id' => $plugin_order_orders_id],
        ];
        $iterator = $DB->request($criteria);
        if (count($iterator) > 0) {
            return $iterator->current()["total"] / 5;
        }

        return 0;
    }


    /**
     * Average mark of a supplier for a question of the survey, on the orders of the active
     * entities
     *
     * @param string $field answer1 to answer5
     */
    public function getNotation($suppliers_id, $field)
    {
        /** @var DBmysql $DB */
        global $DB;

        if (!in_array($field, self::QUESTIONS, true)) {
            return 0;
        }

        $result = $DB->request([
            'SELECT'     => [
                'SUM' => 'survey.' . $field . ' AS total',
                'COUNT' => 'survey.id AS nb',
            ],
            'FROM'       => self::getTable() . ' AS survey',
            'INNER JOIN' => self::getOrderJoin(),
            'WHERE'      => [
                'orders.suppliers_id' => $suppliers_id,
            ] + getEntitiesRestrictCriteria('orders', 'entities_id', '', true),
        ])->current();

        return !empty($result['nb']) ? $result['total'] / $result['nb'] : 0;
    }


    /**
     * The orders of the surveys, of the same supplier
     *
     * @return array<string, mixed> INNER JOIN criteria
     */
    private static function getOrderJoin(): array
    {
        return [
            'glpi_plugin_order_orders AS orders' => [
                'ON' => [
                    'survey' => 'plugin_order_orders_id',
                    'orders' => 'id',
                    ['AND' => ['survey.suppliers_id' => new QueryExpression(DBmysql::quoteName('orders.suppliers_id'))]],
                ],
            ],
        ];
    }


    /**
     * The questions of the survey: their field and label
     *
     * @return array<string, string>
     */
    public static function getQuestions(): array
    {
        return [
            'answer1' => __('Administrative followup quality (contracts, bills, mail, etc.)', 'order'),
            'answer2' => __('Commercial followup quality, visits, responseness', 'order'),
            'answer3' => __('Contacts availability', 'order'),
            'answer4' => __('Quality of supplier intervention', 'order'),
            'answer5' => __('Reliability about annouced delays', 'order'),
        ];
    }

    /**
     * Quality of a supplier, on the supplier: the surveys of its orders, the average mark of
     * each question and the final note (templates/supplier_quality.html.twig)
     */
    public static function showGlobalNotation($suppliers_id)
    {
        /** @var DBmysql $DB */
        global $DB;

        $config = PluginOrderConfig::getConfig();
        if (!$config->canUseSupplierSatisfaction()) {
            return;
        }

        $survey = new self();
        $order  = new PluginOrderOrder();
        $rows   = [];
        $total  = 0;
        foreach (
            $DB->request([
                'SELECT'     => [
                    'orders.id',
                    'orders.entities_id',
                    'orders.name',
                    'survey.comment',
                ],
                'FROM'       => self::getTable() . ' AS survey',
                'INNER JOIN' => self::getOrderJoin(),
                'WHERE'      => [
                    'orders.suppliers_id' => $suppliers_id,
                ] + getEntitiesRestrictCriteria('orders', 'entities_id', '', true),
                'GROUPBY'    => 'survey.id',
            ]) as $row
        ) {
            $note   = $survey->getTotalNotation($row['id']);
            $total += $note;
            $rows[] = [
                'entity'  => Dropdown::getDropdownName('glpi_entities', $row['entities_id']),
                'order'   => $order->getFromDB($row['id']) && $order->can($row['id'], READ)
                    ? $order->getLink()
                    : htmlescape($row['name']),
                'note'    => Html::formatNumber($note),
                'comment' => (string) $row['comment'],
            ];
        }

        $questions = [];
        if ($rows !== []) {
            foreach (self::getQuestions() as $field => $label) {
                $questions[] = [
                    'label' => $label,
                    'note'  => Html::formatNumber($survey->getNotation($suppliers_id, $field)),
                ];
            }
        }

        TemplateRenderer::getInstance()->display('@order/supplier_quality.html.twig', [
            'rows'       => $rows,
            'questions'  => $questions,
            'final_note' => $rows !== [] ? Html::formatNumber($total / count($rows)) : null,
        ]);
    }


    /**
     * Survey of the supplier of an order: a mark from 0 to 5 for each question and a comment
     * (templates/survey_supplier_form.html.twig)
     */
    public function showForm($ID, $options = [])
    {
        if (!self::canView()) {
            return false;
        }

        $orders_id = (int) ($options['plugin_order_orders_id'] ?? -1);
        if ($ID > 0) {
            $this->check($ID, READ);
        } else {
            // Create item
            $input = ['plugin_order_orders_id' => $orders_id];
            $this->check(-1, UPDATE, $input);
        }

        $this->initForm($ID, $options);

        $order = new PluginOrderOrder();
        $order->getFromDB($orders_id);

        $suppliers_id = (int) ($ID > 0 ? $this->fields['suppliers_id'] : ($order->fields['suppliers_id'] ?? 0));
        $supplier     = new Supplier();
        $supplier_html = $supplier->getFromDB($suppliers_id) && $supplier->can($suppliers_id, READ)
            ? $supplier->getLink()
            : htmlescape(Dropdown::getDropdownName('glpi_suppliers', $suppliers_id));

        $questions = [];
        foreach (self::getQuestions() as $field => $label) {
            $questions[] = [
                'field' => $field,
                'label' => $label,
                'input' => self::getNotationInput($field, (int) $this->fields[$field]),
            ];
        }

        $options['entities_id'] = $order->getEntityID();

        TemplateRenderer::getInstance()->display('@order/survey_supplier_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'orders_id'     => $orders_id,
            'is_recursive'  => (int) $order->isRecursive(),
            'suppliers_id'  => $suppliers_id,
            'supplier_html' => $supplier_html,
            'questions'     => $questions,
            'average'       => $ID > 0 ? Html::formatNumber($this->getTotalNotation($this->fields['plugin_order_orders_id'])) : null,
        ]);

        return true;
    }


    /**
     * Tab "Supplier quality" of an order: its survey, which may be deleted
     * (templates/survey_supplier_list.html.twig)
     */
    public static function showOrderSupplierSurvey($ID)
    {
        $order = new PluginOrderOrder();
        $order->getFromDB($ID);

        $survey = new self();
        Session::initNavigateListItems(self::class, __("Order", "order") . " = " . $order->fields["name"]);

        $link = Toolbox::getItemTypeFormURL(self::class);
        $rows = [];
        foreach (getAllDataFromTable(self::getTable(), ['plugin_order_orders_id' => $ID]) as $data) {
            Session::addToNavigateListItems(self::class, (int) $data['id']);
            $rows[] = [
                'id'       => (int) $data['id'],
                'url'      => $link . '?id=' . $data['id'] . '&plugin_order_orders_id=' . $ID,
                'supplier' => Dropdown::getDropdownName('glpi_suppliers', (int) $data['suppliers_id']),
                'note'     => Html::formatNumber($survey->getTotalNotation($ID)),
                'comment'  => (string) $data['comment'],
            ];
        }

        TemplateRenderer::getInstance()->display('@order/survey_supplier_list.html.twig', [
            'rows'      => $rows,
            'orders_id' => (int) $ID,
            'candelete' => $order->can($ID, DELETE),
            'form_url'  => $link,
            'rand'      => mt_rand(),
        ]);
    }

    public function checkIfSupplierSurveyExists($orders_id)
    {
        if ($orders_id) {
            return (countElementsInTable(self::getTable(), ['plugin_order_orders_id' => $orders_id]));
        }

        return false;
    }


    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;
        //Only avaiable since 1.3.0

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();
        if (!$DB->tableExists("glpi_plugin_order_surveysuppliers")) {
            $migration->displayMessage('Installing ' . $table);

            //Installation
            $query = "CREATE TABLE IF NOT EXISTS `glpi_plugin_order_surveysuppliers` (
                  `id` int {$default_key_sign} NOT NULL auto_increment,
                  `entities_id` int {$default_key_sign} NOT NULL default '0',
                  `is_recursive` tinyint NOT NULL default '0',
                  `plugin_order_orders_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_orders (id)',
                  `suppliers_id` int {$default_key_sign} NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)',
                  `answer1` int NOT NULL default 0,
                  `answer2` int NOT NULL default 0,
                  `answer3` int NOT NULL default 0,
                  `answer4` int NOT NULL default 0,
                  `answer5` int NOT NULL default 0,
                  `comment` text,
                  PRIMARY KEY  (`id`),
                  KEY `plugin_order_orders_id` (`plugin_order_orders_id`),
                  KEY `entities_id` (`entities_id`),
                  KEY `suppliers_id` (`suppliers_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        } else {
            //upgrade
            $migration->displayMessage('Upgrading ' . $table);

            //1.2.0
            $migration->changeField($table, "ID", "id", sprintf('int %s NOT NULL auto_increment', $default_key_sign));
            $migration->changeField(
                $table,
                "FK_order",
                "plugin_order_orders_id",
                sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_plugin_order_orders (id)'", $default_key_sign),
            );
            $migration->changeField(
                $table,
                "FK_enterprise",
                "suppliers_id",
                sprintf("int %s NOT NULL default '0' COMMENT 'RELATION to glpi_suppliers (id)'", $default_key_sign),
            );
            if (!PluginOrderConfig::fieldHasType($table, "comment", 'text')) {
                $migration->changeField($table, "comment", "comment", "text");
            }

            $entities_added = $migration->addField($table, "entities_id", sprintf("int %s NOT NULL default '0'", $default_key_sign));
            $migration->addField($table, "is_recursive", "tinyint NOT NULL default '0'");
            $migration->addKey($table, "plugin_order_orders_id");
            $migration->addKey($table, "suppliers_id");
            $migration->migrationOneTable($table);

            //Forward the order entity only when the column has just been created
            //(one query per order on every upgrade otherwise)
            if ($entities_added) {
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
                            'glpi_plugin_order_surveysuppliers',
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

        //Current table name
        $DB->doQuery("DROP TABLE IF EXISTS  `" . self::getTable() . "`");
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof PluginOrderOrder) {
            $config = PluginOrderConfig::getConfig();
            if (
                $config->canUseSupplierSatisfaction()
                && $item->getState() == PluginOrderOrderState::DELIVERED
            ) {
                return self::createTabEntry(__("Supplier quality", "order"), 0, null, 'ti ti-star');
            }
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof PluginOrderOrder) {
            $survey = new self();
            self::showOrderSupplierSurvey($item->getID());
            if (
                !$survey->checkIfSupplierSurveyExists($item->getID())
                && $item->can($item->getID(), UPDATE)
            ) {
                $survey->showForm(-1, ['plugin_order_orders_id' => $item->getID()]);
            }
        }

        return true;
    }
}
