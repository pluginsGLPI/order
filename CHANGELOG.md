# Change Log

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

### Added

- Colored cards for orders, product references and bills on the plugin home page
- Plugin home page with state badges and to-do lists: orders to receive, delivered items to create or link, late orders, references without supplier, delivered items not billed, unpaid bills
- Step-by-step wizards to create an order (template, supplier, information, lines, summary), a product reference (type with its existing references, specifications, suppliers) and a bill (supplier, order, billed items)
- The "+" button of the orders, references and bills lists opens the matching wizard

### Changed

- Plugin configuration split into tabs: general, default values, automatic actions when delivery, order lifecycle
- Twig rendering of the configuration, profile rights, home page, order, product reference, bill, order supplier, reference supplier, supplier quality, delivery, order generation, preferences, document category, order line, order bills, order validation, budget orders, reference orders and transfer forms and tabs, and of the bill actions, reference price, item generation dropdowns and inline number Ajax fragments
- A new product reference opens in the same tabbed form as a new order
- Supplier quality marks use the GLPI star rating instead of the removed rateit library
- The lines of a delivered reference fold under its summary, and its bulk delivery form opens in place instead of being loaded by Ajax
- The "Bills" tab of an order lists its lines with the same folded groups as the "Orders" tab of a bill
- The "Orders" tab of a document category shows the order icon, and the other item types and their types have an icon
- The order templates list keeps the header and menu of the plugin, and a template may be renamed from its form
- Remove the unused "generation", "createLink" and "deleteLink" actions of ajax/linkactions.php
- Remove unused methods PluginOrderOrder::displayAlertOverBudget(), PluginOrderReference::dropdownAllItems(), PluginOrderBill::queryRef() and PluginOrderBill::showOrder()

### Fixed

- Saving the plugin configuration now requires the right to update the GLPI configuration
- Adding, updating or deleting an order supplier detail, a reference supplier or a supplier quality survey now checks the rights on each line and its entity, not only the global right
- Purging an order now requires the purge right (and a POST request), restoring it the delete right, as shown by the form buttons
- Purging a bill now requires the purge right, and the bill form only accepts POST requests
- A user can only see and save their own order preferences (template and signature)
- The signature of another user (a file named after their login) can no longer be chosen, viewed or used to generate an order; shared signatures (not named after a login) stay usable by everyone
- The comment of an order line is escaped in its tooltip, and the order name and survey comment in the supplier quality tab
- The order number is no longer mandatory in an order template; the order name and number show the autofill mark of GLPI
- Tab names containing an apostrophe (order lifecycle, etc.) are no longer displayed HTML-escaped
- The new order form no longer raises a MySQL warning when loading the contacts of an empty supplier
- Bill "Associated items" tab lists every billed order line with its delivery status, instead of one wrong line per item type
- Bill "Orders" tab shows the type and model of each line, and links to the right bill
- The bill number is marked as mandatory in the form and can no longer be emptied on update
- The product reference form offers the model list for every item type that has models
- The supplier "Supplier quality" tab now lists the surveys of the supplier orders and no longer divides by zero without survey
- The delivery form of an order line opens with its history tab, and its read-only delivery number is no longer output as HTML
- The "Bills" tab of an order shows the value and paid value of its bills, and the manufacturer column no longer shows the entity
- The order line form no longer offers a delete button that did nothing
- The orders of a budget and of a product reference only list the orders of the visible entities, and the reference ones no longer include the free references of the same id
- The budget already used counts all the orders of the budget instead of the displayed page, and no longer counts the canceled ones
- Unlinking an order from a budget requires a POST request, and is only offered when the order may be updated
- The order and product reference lists show the standard GLPI access denied page
- Choosing a reference with no price for the supplier no longer raises a PHP warning
- The inline edition of the price and discount of a single order line keeps the field name, and the edited fields keep their style and maximum
- In the item generation form, changing the entity of all items no longer breaks the location, group and state lists applied to all items, nor offers a group multiple choice when not allowed

## [2.13.1] - 2026-12-09

### Added

- Add Transifex translations link to README

### Changed

- Make the plugin compatible with the Content Security Policy (requires the GLPI release with CSP support)

### Fixed

- An order can no longer be locked by picking, from its form, a status that only the validation workflow should set
- Default order status labels are no longer stored HTML-escaped
- Faster order form, reception, bills and budget tabs on large volumes (missing indexes, budget check and prices read in one query)
- The order item search no longer fails when the product name or manufacturer reference column is displayed, and its price columns have the right labels

## [2.13.0] - 2026-10-06

### Added

- GLPI 12 compatibility

### Fixed

- Automatic generation on delivery no longer creates a consumable model per received consumable
- CI: fix Psalm cache directory, drop the stray `glpi-project/tools` composer dependency, declare a unique composer autoloader suffix
- Plugin upgrade no longer rebuilds tables whose columns already have the expected type, nor replays legacy data migrations, which made it time out on large databases (#616)

## [2.12.11] - 2026-09-18

### Fixed

- Order detail price and discount updates are now restricted to items of the current order

## [2.12.10] - 2026-09-11

### Fixed

- Fix `Take item delivery` and `Cancel reception` action for `Software License`
- Fix missing rights checks
- Fix unescaped output in order/reception forms
- Fix fatal error on profile deletion caused by a stale `glpi_plugin_order_profiles` relation declaration
- Fix SQL error during item generation when the reference's template has financial information

## [2.12.9] - 2026-08-04

### Added
- Add grouped actions to link consumables and related items

## [2.12.8] - 2026-06-24

### Added
- Add an `Orderable` capacity for GLPI 11 custom asset definitions.

## [2.12.7] - 2026-06-03

### Fixed

- Clean plugin uninstall residual data
- Fix generate associated item massive action
- Prevent invalid references and non-existent classes during generate item flow.
- Remove unnecessary message during plugin installation
- Update locales
- Fix getDatabaseRelations() declarations to fix warnings on order deletion
- Fix `glpi_plugin_order_referencefrees` table not removed on uninstall


## [2.12.6] - 2026-02-23

### Fixed

- Fix SQL query error when displaying deliveries
- Fix error during generate associated material action
- Fix SQL warning during installation

## [2.12.5] - 2026-01-08

### Fixed

- Fix `Validation` tab from `Order`
- Fix invalid relations declared
- Fix uninstall method
- Fix action to link an existing item

## [2.12.4] - 2025-12-02

### Fixed

- Fix `order` search option from `Bill`
- Fix SQL error : Truncated incorrect DOUBLE value: `glpi_plugin_order_orders_items.plugin_order_orders_id`
- Fix missing PDF generation menu
- Fix warning: Invalid relations declared between `glpi_plugin_order_accountsections` and `glpi_plugin_order_accountsections` table.

### Added

- Add missing `value` / `num_order` from `Bill` search option

## [2.12.3] - 2025-11-25

### Fixed

- Fix SQL syntax errors in cronComputeLateOrders cron task

## [2.12.2] - 2025-11-13

### Fixed

- Restore inline editing functionality in items tab
- Fix the 'Missing table name' error message on the order.
- Add missing mass input field for immobilization number.

## [2.12.1] - 2025-10-14

### Fixed

- SQL expression in supplier survey total calculation
- Add `users_id_tech` field field for tech assignment compatibility

## [2.12.0] - 2025-10-01

### Added

- GLPI 11 compatibility

## [2.11.3] - 2025-10-14

### Fixed

- Add missing mass input field for immobilization number
- SQL expression in supplier survey total calculation

## [2.11.2] - 2025-08-07

- Update exemple.odt file to include ecotax tags
- Fix icon for `transfer` action
- Fix reference form error when ecotax_price field is not set
- Fix expanding all rows in table shows incorrect reference

## [2.11.1] - 2025-07-11

### Fixed

- Fix ODT export generation

## [2.11.0] - 2025-07-10

### Fixed

- Improved access control checks when updating user preferences
- Access checks improved for ODT export generation.
- Added missing access control.


### Added

- Add eco responsibility fees
- Addition of a massive action “Cancel receipt” (in the “attachments” tab)
- Batch data entry for item generation
- Add massive selection for delivered items
- Duplicate the delivery button at the top of the reception list

### Changed

- Implement `Twig` template for order items list and associated items

## [2.10.7] - 2025-03-19

- Fixed the cumulative total order price (TTC) calculation in budgets.
- Paid invoice changes status to Paid

## [2.10.6] - 2024-03-08

### Changed

- Fix error message during plugin update
- Fix few errors messages in debug mode


## [2.10.5] - 2024-02-23

### Changed

- Restores the ability to clone an order


## [1.9.6] - 2017-03-03

**Compatible with GLPI 0.85 and above**

### Added

- add parameter in config (Ask) to allow change of these 3 fields during each reception

### Changed

- fix bill creation on non default GLPI display method
- fix error in supplier notation
- fix various minor issues on ODT generation
- fix wrong call to CONFIG_ASK constant
- missing getTable function preventing data injection
