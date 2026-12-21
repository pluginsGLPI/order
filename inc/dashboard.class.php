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
use Safe\DateTime;

/**
 * Home page of the plugin (front/menu.php): for the orders, the product references and the bills
 * the user may view, the count of each state as badges linked to the filtered list, and the
 * lists of what remains to be done (templates/dashboard.html.twig)
 */
class PluginOrderDashboard
{
    /** Rows of a list of things to be done shown on the page, the others are in the full list */
    public const LIST_LIMIT = 10;

    /**
     * Context of templates/dashboard.html.twig, with the blocks of the objects the user may view
     *
     * @return array<string, mixed>
     */
    public static function getContext(): array
    {
        return [
            'orders'     => PluginOrderOrder::canView() ? self::getOrdersBlock() : null,
            'references' => PluginOrderReference::canView() ? self::getReferencesBlock() : null,
            'bills'      => PluginOrderBill::canView() ? self::getBillsBlock() : null,
            'limit'      => self::LIST_LIMIT,
        ];
    }


    /**
     * Search URL of an itemtype, filtered on the given criteria
     *
     * @param class-string<CommonDBTM> $itemtype
     * @param list<array{field: int, searchtype: string, value: mixed}> $criteria
     */
    public static function getSearchLink(string $itemtype, array $criteria, array $params = []): string
    {
        return $itemtype::getSearchURL() . '?' . Toolbox::append_params([
            'criteria' => $criteria,
            'reset'    => 'reset',
        ] + $params);
    }


    /**
     * List of an itemtype without the criteria of the last search
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function getListURL(string $itemtype): string
    {
        return $itemtype::getSearchURL() . '?reset=reset';
    }


    /**
     * Colour of the badge of a state of order, from the states of the configuration
     */
    public static function getOrderStateColor(int $states_id): string
    {
        $config = PluginOrderConfig::getConfig();

        return match ($states_id) {
            (int) $config->getDraftState()              => 'secondary',
            (int) $config->getWaitingForApprovalState() => 'yellow',
            (int) $config->getApprovedState()           => 'azure',
            (int) $config->getPartiallyDeliveredState() => 'purple',
            (int) $config->getDeliveredState()          => 'teal',
            (int) $config->getPaidState()               => 'green',
            (int) $config->getCanceledState()           => 'red',
            default                                     => 'secondary',
        };
    }


    /**
     * Restriction of the orders: the visible ones, out of the trash and the templates
     *
     * @return array<mixed>
     */
    private static function getOrdersCriteria(string $alias): array
    {
        return [
            $alias . '.is_template' => 0,
            $alias . '.is_deleted'  => 0,
        ] + getEntitiesRestrictCriteria($alias, 'entities_id', '', true);
    }


    /**
     * @return array<string, mixed>
     */
    private static function getOrdersBlock(): array
    {
        /**
         * @var DBmysql $DB
         * @var array $CFG_GLPI
         */
        global $DB, $CFG_GLPI;

        $config = PluginOrderConfig::getConfig();
        $table  = PluginOrderOrder::getTable();

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['o.plugin_order_orderstates_id AS states_id', 'COUNT' => 'o.id AS nb'],
                'FROM'   => $table . ' AS o',
                'WHERE'  => self::getOrdersCriteria('o'),
                'GROUP'  => 'o.plugin_order_orderstates_id',
            ]) as $row
        ) {
            $counts[(int) $row['states_id']] = (int) $row['nb'];
        }

        $states = [];
        foreach (
            $DB->request([
                'FROM'  => PluginOrderOrderState::getTable(),
                'ORDER' => 'id',
            ]) as $row
        ) {
            $id       = (int) $row['id'];
            $states[] = [
                'label' => Dropdown::getDropdownName(PluginOrderOrderState::getTable(), $id),
                'count' => $counts[$id] ?? 0,
                'color' => self::getOrderStateColor($id),
                'url'   => self::getSearchLink(PluginOrderOrder::class, [
                    ['field' => 5, 'searchtype' => 'equals', 'value' => $id],
                ]),
            ];
        }

        return [
            'total'        => array_sum($counts),
            'states'       => $states,
            'can_create'   => PluginOrderOrder::canCreate(),
            'url_wizard'   => PluginOrderWizard::getWizardURL('order'),
            'url_list'     => self::getListURL(PluginOrderOrder::class),
            // Templates listed by the core, in the menu of the plugin, as the "Templates" link of the menu
            'url_template' => PluginOrderOrder::canCreate()
                ? $CFG_GLPI['root_doc'] . '/plugins/order/front/order.templates.php?add=0'
                : null,
            'to_receive'   => self::getOrdersToReceive(),
            'to_link'      => self::getOrdersToLink(),
            'late'         => self::getLateOrders(),
            // The late orders of the tile: is_late is never reset, so the same states are excluded
            'is_late_url'  => self::getSearchLink(PluginOrderOrder::class, [
                ['field' => 14, 'searchtype' => 'equals', 'value' => 1],
                ['link' => 'AND', 'field' => 5, 'searchtype' => 'notequals', 'value' => (int) $config->getDeliveredState()],
                ['link' => 'AND', 'field' => 5, 'searchtype' => 'notequals', 'value' => (int) $config->getPaidState()],
                ['link' => 'AND', 'field' => 5, 'searchtype' => 'notequals', 'value' => (int) $config->getCanceledState()],
            ]),
            'receive_url'  => self::getSearchLink(PluginOrderOrder::class, [
                ['field' => 5, 'searchtype' => 'equals', 'value' => (int) $config->getApprovedState()],
                ['link' => 'OR', 'field' => 5, 'searchtype' => 'equals', 'value' => (int) $config->getPartiallyDeliveredState()],
            ]),
        ];
    }


    /**
     * Common columns of an order of a list
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function getOrderRow(array $row, string $forcetab = ''): array
    {
        $url = PluginOrderOrder::getFormURLWithID((int) $row['id']);
        if ($forcetab !== '') {
            $url .= '&forcetab=' . $forcetab;
        }

        $duedate = (string) ($row['duedate'] ?? '');

        return [
            'num_order' => (string) $row['num_order'],
            'name'      => (string) $row['name'],
            'supplier'  => (int) $row['suppliers_id'] > 0
                ? Dropdown::getDropdownName(Supplier::getTable(), (int) $row['suppliers_id'])
                : '',
            'entity'    => Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
            'state'     => Dropdown::getDropdownName(PluginOrderOrderState::getTable(), (int) $row['plugin_order_orderstates_id']),
            'color'     => self::getOrderStateColor((int) $row['plugin_order_orderstates_id']),
            'duedate'   => $duedate !== '' ? Html::convDate($duedate) : '',
            'is_late'   => $duedate !== '' && $duedate < date('Y-m-d'),
            'url'       => $url,
        ];
    }


    /**
     * Orders validated or being delivered with items still to be delivered
     *
     * @return array{count: int, items: int, rows: list<array<string, mixed>>}
     */
    public static function getOrdersToReceive(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $config   = PluginOrderConfig::getConfig();
        $iterator = $DB->request([
            'SELECT'     => [
                'o.id', 'o.name', 'o.num_order', 'o.suppliers_id', 'o.entities_id',
                'o.plugin_order_orderstates_id', 'o.duedate',
                'COUNT' => 'i.id AS total',
                new QueryExpression(
                    'SUM(CASE WHEN ' . DBmysql::quoteName('i.states_id') . ' = '
                    . PluginOrderOrder::ORDER_DEVICE_NOT_DELIVRED . ' THEN 1 ELSE 0 END) AS '
                    . DBmysql::quoteName('remaining'),
                ),
            ],
            'FROM'       => PluginOrderOrder::getTable() . ' AS o',
            'INNER JOIN' => [
                PluginOrderOrder_Item::getTable() . ' AS i' => [
                    'ON' => ['i' => 'plugin_order_orders_id', 'o' => 'id'],
                ],
            ],
            'WHERE'      => [
                'o.plugin_order_orderstates_id' => [
                    (int) $config->getApprovedState(),
                    (int) $config->getPartiallyDeliveredState(),
                ],
            ] + self::getOrdersCriteria('o'),
            'GROUPBY'    => ['o.id'],
            'HAVING'     => ['remaining' => ['>', 0]],
            'ORDER'      => ['o.duedate', 'o.id'],
        ]);

        $rows  = [];
        $items = 0;
        foreach ($iterator as $row) {
            $items += (int) $row['remaining'];
            if (count($rows) < self::LIST_LIMIT) {
                $rows[] = self::getOrderRow($row, 'PluginOrderReception$1') + [
                    'remaining' => (int) $row['remaining'],
                    'total'     => (int) $row['total'],
                ];
            }
        }

        return ['count' => count($iterator), 'items' => $items, 'rows' => $rows];
    }


    /**
     * Orders with delivered items not yet created or linked to an asset, except the free
     * references and the "other" items which create no asset
     *
     * @return array{count: int, items: int, rows: list<array<string, mixed>>}
     */
    public static function getOrdersToLink(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $config   = PluginOrderConfig::getConfig();
        $iterator = $DB->request([
            'SELECT'     => [
                'o.id', 'o.name', 'o.num_order', 'o.suppliers_id', 'o.entities_id',
                'o.plugin_order_orderstates_id', 'o.duedate',
                'COUNT' => 'i.id AS nb',
                new QueryExpression(
                    'GROUP_CONCAT(DISTINCT ' . DBmysql::quoteName('i.itemtype') . ') AS '
                    . DBmysql::quoteName('itemtypes'),
                ),
            ],
            'FROM'       => PluginOrderOrder::getTable() . ' AS o',
            'INNER JOIN' => [
                PluginOrderOrder_Item::getTable() . ' AS i' => [
                    'ON' => ['i' => 'plugin_order_orders_id', 'o' => 'id'],
                ],
            ],
            'WHERE'      => [
                'i.states_id' => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
                'i.items_id'  => 0,
                'NOT'         => ['i.itemtype' => [PluginOrderReferenceFree::class, PluginOrderOther::class]],
                ['NOT' => ['o.plugin_order_orderstates_id' => (int) $config->getCanceledState()]],
            ] + self::getOrdersCriteria('o'),
            'GROUPBY'    => ['o.id'],
            'ORDER'      => ['o.order_date DESC', 'o.id DESC'],
        ]);

        $rows  = [];
        $items = 0;
        foreach ($iterator as $row) {
            $items += (int) $row['nb'];
            if (count($rows) < self::LIST_LIMIT) {
                $types = [];
                foreach (explode(',', (string) $row['itemtypes']) as $itemtype) {
                    $item    = getItemForItemtype($itemtype);
                    $types[] = $item !== false ? $item::getTypeName(1) : $itemtype;
                }

                $rows[] = self::getOrderRow($row, 'PluginOrderLink$1') + [
                    'items' => (int) $row['nb'],
                    'types' => implode(', ', $types),
                ];
            }
        }

        return ['count' => count($iterator), 'items' => $items, 'rows' => $rows];
    }


    /**
     * Orders marked late by the automatic action of the plugin, still to be delivered
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    public static function getLateOrders(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $config   = PluginOrderConfig::getConfig();
        $iterator = $DB->request([
            'FROM'  => PluginOrderOrder::getTable() . ' AS o',
            'WHERE' => [
                'o.is_late' => 1,
                'NOT'       => ['o.plugin_order_orderstates_id' => [
                    (int) $config->getDeliveredState(),
                    (int) $config->getPaidState(),
                    (int) $config->getCanceledState(),
                ]],
            ] + self::getOrdersCriteria('o'),
            'ORDER' => ['o.duedate', 'o.id'],
        ]);

        $rows  = [];
        $today = new DateTime(date('Y-m-d'));
        foreach ($iterator as $row) {
            if (count($rows) >= self::LIST_LIMIT) {
                break;
            }

            $days = 0;
            if (!empty($row['duedate'])) {
                $days = max(0, (int) (new DateTime((string) $row['duedate']))->diff($today)->format('%r%a'));
            }

            $rows[] = self::getOrderRow($row) + ['days' => $days];
        }

        return ['count' => count($iterator), 'rows' => $rows];
    }


    /**
     * @return array<string, mixed>
     */
    private static function getReferencesBlock(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $table    = PluginOrderReference::getTable();
        $entities = getEntitiesRestrictCriteria('r', 'entities_id', '', true);

        $types = [];
        foreach (
            $DB->request([
                'SELECT' => ['r.itemtype', 'COUNT' => 'r.id AS nb'],
                'FROM'   => $table . ' AS r',
                'WHERE'  => ['r.is_deleted' => 0, 'r.is_active' => 1] + $entities,
                'GROUP'  => 'r.itemtype',
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            $item     = getItemForItemtype($itemtype);
            $types[]  = [
                'label' => $item !== false ? $item::getTypeName(1) : $itemtype,
                'count' => (int) $row['nb'],
                'url'   => self::getSearchLink(PluginOrderReference::class, [
                    ['field' => 3, 'searchtype' => 'equals', 'value' => $itemtype],
                    ['link' => 'AND', 'field' => 31, 'searchtype' => 'equals', 'value' => 1],
                ]),
            ];
        }

        usort($types, fn(array $a, array $b): int => $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']));

        $count = static fn(array $where): int => countElementsInTable($table . ' AS r', $where + $entities);

        $active   = $count(['r.is_deleted' => 0, 'r.is_active' => 1]);
        $inactive = $count(['r.is_deleted' => 0, 'r.is_active' => 0]);
        $trash    = $count(['r.is_deleted' => 1]);

        return [
            'total'        => $active + $inactive,
            'active'       => $active,
            'types'        => $types,
            'states'       => [
                [
                    'label' => __('Active'),
                    'count' => $active,
                    'color' => 'green',
                    'url'   => self::getSearchLink(PluginOrderReference::class, [
                        ['field' => 31, 'searchtype' => 'equals', 'value' => 1],
                    ]),
                ], [
                    'label' => __('Inactive'),
                    'count' => $inactive,
                    'color' => 'secondary',
                    'url'   => self::getSearchLink(PluginOrderReference::class, [
                        ['field' => 31, 'searchtype' => 'equals', 'value' => 0],
                    ]),
                ], [
                    'label' => __('Deleted'),
                    'count' => $trash,
                    'color' => 'red',
                    'url'   => PluginOrderReference::getSearchURL() . '?' . Toolbox::append_params([
                        'is_deleted' => 1,
                        'reset'      => 'reset',
                    ]),
                ],
            ],
            'without_supplier' => self::getReferencesWithoutSupplier(),
            'can_create'       => PluginOrderReference::canCreate(),
            'url_wizard'       => PluginOrderWizard::getWizardURL('reference'),
            'url_list'         => self::getListURL(PluginOrderReference::class),
        ];
    }


    /**
     * Active references with no supplier, which may not be ordered
     *
     * @return array{count: int, rows: list<array<string, mixed>>}
     */
    public static function getReferencesWithoutSupplier(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $iterator = $DB->request([
            'SELECT'    => ['r.id', 'r.name', 'r.itemtype', 'r.manufacturers_id', 'r.entities_id'],
            'FROM'      => PluginOrderReference::getTable() . ' AS r',
            'LEFT JOIN' => [
                PluginOrderReference_Supplier::getTable() . ' AS s' => [
                    'ON' => ['s' => 'plugin_order_references_id', 'r' => 'id'],
                ],
            ],
            'WHERE'     => [
                'r.is_deleted' => 0,
                'r.is_active'  => 1,
                's.id'         => null,
            ] + getEntitiesRestrictCriteria('r', 'entities_id', '', true),
            'ORDER'     => ['r.name'],
        ]);

        $rows = [];
        foreach ($iterator as $row) {
            if (count($rows) >= self::LIST_LIMIT) {
                break;
            }

            $item   = getItemForItemtype((string) $row['itemtype']);
            $rows[] = [
                'name'         => (string) $row['name'],
                'type'         => $item !== false ? $item::getTypeName(1) : (string) $row['itemtype'],
                'manufacturer' => (int) $row['manufacturers_id'] > 0
                    ? Dropdown::getDropdownName(Manufacturer::getTable(), (int) $row['manufacturers_id'])
                    : '',
                'entity'       => Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
                'url'          => PluginOrderReference::getFormURLWithID((int) $row['id'])
                    . '&forcetab=PluginOrderReference_Supplier$1',
            ];
        }

        return ['count' => count($iterator), 'rows' => $rows];
    }


    /**
     * @return array<string, mixed>
     */
    private static function getBillsBlock(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $table    = PluginOrderBill::getTable();
        $entities = getEntitiesRestrictCriteria('b', 'entities_id', '', true);

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['b.plugin_order_billstates_id AS states_id', 'COUNT' => 'b.id AS nb'],
                'FROM'   => $table . ' AS b',
                'WHERE'  => $entities,
                'GROUP'  => 'b.plugin_order_billstates_id',
            ]) as $row
        ) {
            $counts[(int) $row['states_id']] = (int) $row['nb'];
        }

        // Labels of PluginOrderBillState::getStates(), not escaped: the template escapes them
        $states = [];
        foreach (
            [
                PluginOrderBillState::NOTPAID => __('Being paid', 'order'),
                PluginOrderBillState::PAID    => __('Paid', 'order'),
            ] as $id => $label
        ) {
            $states[] = [
                'label' => $label,
                'count' => $counts[$id] ?? 0,
                'color' => $id === PluginOrderBillState::PAID ? 'green' : 'yellow',
                'url'   => self::getSearchLink(PluginOrderBill::class, [
                    ['field' => 6, 'searchtype' => 'equals', 'value' => $id],
                ]),
            ];
        }

        return [
            'total'       => array_sum($counts),
            'states'      => $states,
            // Orders, with their supplier and amount: not without the right to view them
            'not_billed'  => PluginOrderOrder::canView() ? self::getOrdersNotBilled() : null,
            'unpaid'      => self::getUnpaidBills(),
            'can_create'  => PluginOrderBill::canCreate(),
            'url_wizard'  => PluginOrderWizard::getWizardURL('bill'),
            'url_list'    => self::getListURL(PluginOrderBill::class),
        ];
    }


    /**
     * Orders with delivered items linked to no bill
     *
     * @return array{count: int, items: int, rows: list<array<string, mixed>>}
     */
    public static function getOrdersNotBilled(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $config   = PluginOrderConfig::getConfig();
        $iterator = $DB->request([
            'SELECT'     => [
                'o.id', 'o.name', 'o.num_order', 'o.suppliers_id', 'o.entities_id',
                'o.plugin_order_orderstates_id', 'o.duedate',
                'COUNT' => 'i.id AS nb',
                'SUM'   => 'i.price_ati AS total',
            ],
            'FROM'       => PluginOrderOrder::getTable() . ' AS o',
            'INNER JOIN' => [
                PluginOrderOrder_Item::getTable() . ' AS i' => [
                    'ON' => ['i' => 'plugin_order_orders_id', 'o' => 'id'],
                ],
            ],
            'WHERE'      => [
                'i.states_id'             => PluginOrderOrder::ORDER_DEVICE_DELIVRED,
                'i.plugin_order_bills_id' => 0,
                'NOT'                     => ['o.plugin_order_orderstates_id' => (int) $config->getCanceledState()],
            ] + self::getOrdersCriteria('o'),
            'GROUPBY'    => ['o.id'],
            'ORDER'      => ['o.order_date', 'o.id'],
        ]);

        $rows  = [];
        $items = 0;
        foreach ($iterator as $row) {
            $items += (int) $row['nb'];
            if (count($rows) < self::LIST_LIMIT) {
                $rows[] = self::getOrderRow($row) + [
                    'items'      => (int) $row['nb'],
                    'total'      => Html::formatNumber((float) $row['total']),
                    'url_wizard' => PluginOrderWizard::getWizardURL('bill', ['plugin_order_orders_id' => (int) $row['id']]),
                ];
            }
        }

        return ['count' => count($iterator), 'items' => $items, 'rows' => $rows];
    }


    /**
     * Bills being paid, with their total value
     *
     * @return array{count: int, total: string, rows: list<array<string, mixed>>}
     */
    public static function getUnpaidBills(): array
    {
        /** @var DBmysql $DB */
        global $DB;

        $iterator = $DB->request([
            'FROM'  => PluginOrderBill::getTable() . ' AS b',
            'WHERE' => [
                'b.plugin_order_billstates_id' => PluginOrderBillState::NOTPAID,
            ] + getEntitiesRestrictCriteria('b', 'entities_id', '', true),
            'ORDER' => ['b.billdate', 'b.id'],
        ]);

        $rows  = [];
        $total = 0.0;
        foreach ($iterator as $row) {
            $total += (float) $row['value'];
            if (count($rows) < self::LIST_LIMIT) {
                $rows[] = [
                    'number'   => (string) $row['number'],
                    'name'     => (string) $row['name'],
                    'supplier' => (int) $row['suppliers_id'] > 0
                        ? Dropdown::getDropdownName(Supplier::getTable(), (int) $row['suppliers_id'])
                        : '',
                    'order'    => (int) $row['plugin_order_orders_id'] > 0
                        ? Dropdown::getDropdownName(PluginOrderOrder::getTable(), (int) $row['plugin_order_orders_id'])
                        : '',
                    'billdate' => Html::convDate((string) $row['billdate']),
                    'value'    => Html::formatNumber((float) $row['value']),
                    'url'      => PluginOrderBill::getFormURLWithID((int) $row['id']),
                ];
            }
        }

        return ['count' => count($iterator), 'total' => Html::formatNumber($total), 'rows' => $rows];
    }
}
