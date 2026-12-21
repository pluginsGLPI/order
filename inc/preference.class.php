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

use function Safe\filemtime;
use function Safe\filetype;
use function Safe\opendir;

class PluginOrderPreference extends CommonDBTM
{
    public static function checkIfPreferenceExists($users_id)
    {
        return self::checkPreferenceValue('id', $users_id);
    }


    public function addDefaultPreference($users_id)
    {
        $id = self::checkIfPreferenceExists($users_id);
        if (!$id) {
            $input["users_id"] = $users_id;
            $input["template"] = "";
            $input["sign"]     = "";
            $id = $this->add($input);
        }

        return $id;
    }


    /**
     *
     * Get a preference for an user
     * @since 1.5.3
     * param unknown_type preference field to get
     * param unknown_type user ID
     * return preference value or 0
     */
    public static function checkPreferenceValue($field, $users_id = 0)
    {
        $data = getAllDataFromTable(self::getTable(), ['users_id' => $users_id]);
        if ($data !== []) {
            $first = array_pop($data);
            return $first[$field];
        }

        return 0;
    }


    public static function checkPreferenceSignatureValue($users_id = 0)
    {
        return self::checkPreferenceValue('sign', $users_id);
    }


    public static function checkPreferenceTemplateValue($users_id)
    {
        return self::checkPreferenceValue('template', $users_id);
    }


    /**
     *
     * Display a dropdown of all ODT template files available
     * @since 1.5.3
     * @param $value
     */
    public static function dropdownFileTemplates($value = '')
    {
        return self::dropdownListFiles(
            'template',
            PLUGIN_ORDER_TEMPLATE_EXTENSION,
            PLUGIN_ORDER_TEMPLATE_DIR,
            $value,
        );
    }


    /**
     *
     * Display a dropdown of all PNG signatures files available
     * @since 1.5.3
     * @param $value
     */
    public static function dropdownFileSignatures($value = '', $empy_value = true)
    {
        return self::dropdownListFiles(
            'sign',
            PLUGIN_ORDER_SIGNATURE_EXTENSION,
            PLUGIN_ORDER_SIGNATURE_DIR,
            $value,
        );
    }


    /**
     *
     * Display a dropdown which contains all files of a certain type in a directory
     * @since 1.5.3
     * @param $name dropdown name
     * @param array $extension list files of this extension only
     * @param $directory directory in which to look for files
     * @param $value
     */
    public static function dropdownListFiles($name, $extension, $directory, $value = '')
    {
        $files  = self::getFiles($directory, $extension);
        $values = [];
        if (empty($files)) {
            $values[0] = Dropdown::EMPTY_VALUE;
        }

        foreach ($files as $file) {
            $values[$file[0]] = $file[0];
        }

        return Dropdown::showFromArray($name, $values, ['value' => $value]);
    }


    /**
     *
     * Check if at least one template exists
     * @since 1.5.3
     * @return bool true if at least one template exists, false otherwise
     */
    public static function atLeastOneTemplateExists()
    {
        $files = self::getFiles(PLUGIN_ORDER_TEMPLATE_DIR, PLUGIN_ORDER_TEMPLATE_EXTENSION);
        return (!empty($files));
    }


    /**
     *
     * Check if at least one signature exists
     * @since 1.5.3
     * @return bool  true if at least one signature exists, false otherwise
     */
    public static function atLeastOneSignatureExists()
    {
        $files = self::getFiles(PLUGIN_ORDER_SIGNATURE_DIR, PLUGIN_ORDER_SIGNATURE_EXTENSION);
        return (!empty($files));
    }


    public function showForm($ID, array $options = [])
    {
        /** @var array $CFG_GLPI */
        global $CFG_GLPI;

        // A user only sees and saves their own preferences
        if (!$this->getFromDB($ID) || $this->fields['users_id'] != Session::getLoginUserID()) {
            return false;
        }

        $version = plugin_version_order();

        echo "<form method='post' action='" . Toolbox::getItemTypeFormURL(self::class) . "'><div align='center'>";
        echo "<table class='tab_cadre_fixe' cellpadding='5'>";
        echo "<tr><th colspan='2'>" . $version['name'] . " - " . $version['version'] . "</th></tr>";
        echo "<tr class='tab_bg_2'><td align='center'>" . __s("Use this model", "order") . "</td>";
        echo "<td align='center'>";
        self::dropdownFileTemplates($this->fields["template"]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_2'><td align='center'>" . __s("Use this sign", "order") . "</td>";
        echo "<td align='center'>";
        self::dropdownFileSignatures($this->fields["sign"]);
        echo "</td></tr>";

        if (isset($this->fields["sign"]) && !empty($this->fields["sign"])) {
            echo "<tr class='tab_bg_2'><td align='center' colspan='2'>";
            echo "<img src='" . $CFG_GLPI['root_doc'] . "/plugins/order/front/signature.php?sign=" . rawurlencode((string) $this->fields["sign"]) . "'>";
            echo "</td></tr>";
        }

        echo "<tr class='tab_bg_2'><td align='center' colspan='2'>";
        echo Html::hidden('id', ['value' => $ID]);
        echo Html::hidden('users_id', ['value' => $this->fields['users_id']]);
        echo "<input type='submit' name='update' value='" . _sx('button', 'Post') . "' class='submit' ></td>";
        echo "</tr>";

        echo "</table>";
        echo "</div>";
        Html::closeForm();
        return true;
    }


    /**
     * Whether the current user may use a signature file: their own one (its name, without its
     * extension, is their login, case insensitive) or a shared one (its name is not the login of
     * any user). The signature of another user may not be used.
     */
    public static function isUsableSignature(string $filename): bool
    {
        $login = strtolower((string) ($_SESSION['glpiname'] ?? ''));
        if ($login === '' || $filename === '' || $filename !== basename($filename)) {
            return false;
        }

        $parts     = explode('.', $filename);
        $extension = strtolower(array_pop($parts));
        $name      = implode('.', $parts);
        if ($name === '' || !in_array($extension, PLUGIN_ORDER_SIGNATURE_EXTENSION, true)) {
            return false;
        }

        if (strtolower($name) === $login) {
            return true;
        }

        // The login comparison of the database ignores the case
        return countElementsInTable(User::getTable(), ['name' => $name]) === 0;
    }


    public function prepareInputForUpdate($input)
    {
        // The signature of another user may not be chosen
        if (!empty($input['sign']) && !self::isUsableSignature((string) $input['sign'])) {
            $input['sign'] = '';
        }

        return parent::prepareInputForUpdate($input);
    }

    public static function getFiles($directory, $ext)
    {
        $array_file = [];

        if (is_dir($directory) && $dh = opendir($directory)) {
            while (($file = readdir($dh)) !== false) {
                $filename  = $file;
                $filetype  = filetype($directory . $file);
                $filedate  = Html::convDate(date("Y-m-d", filemtime($directory . $file)));
                $basename  = explode('.', basename($filename));
                $extension = array_pop($basename);
                if ($filename === ".." || $filename === ".") {
                    echo "";
                } elseif ($filetype === 'file' && in_array($extension, $ext)) {
                    // A user does not see the signatures of the other users
                    if ($ext === PLUGIN_ORDER_SIGNATURE_EXTENSION) {
                        if (self::isUsableSignature($filename)) {
                            $array_file[] = [$filename, $filedate, $extension];
                        }
                    } else {
                        $array_file[] = [$filename, $filedate, $extension];
                    }
                }
            }

            closedir($dh);
        }

        rsort($array_file);

        return $array_file;
    }


    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        //Only avaiable since 1.2.0
        $table = self::getTable();
        if (!$DB->tableExists($table)) {
            $migration->displayMessage('Installing ' . $table);

            $query = "CREATE TABLE `{$table}` (
                  `id` int {$default_key_sign} NOT NULL auto_increment,
                  `users_id` int {$default_key_sign} NOT NULL default 0,
                  `template` varchar(255) default NULL,
                  `sign` varchar(255) default NULL,
                  PRIMARY KEY  (`id`),
                  KEY `users_id` (`users_id`)
               ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        } else {
            //1.5.3
            $migration->changeField($table, 'ID', 'id', sprintf('int %s NOT NULL auto_increment', $default_key_sign));
            $migration->changeField($table, 'user_id', 'users_id', sprintf("INT %s NOT NULL DEFAULT '0'", $default_key_sign));
            $migration->addKey($table, 'users_id');
            $migration->migrationOneTable($table);
        }
    }


    public static function uninstall()
    {
        /** @var DBmysql $DB */
        global $DB;

        //Current table name
        $DB->doQuery("DROP TABLE IF EXISTS `" . self::getTable() . "`");
    }

    /**
     * @return array|string
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item::class === 'Preference') {
            return self::createTabEntry(
                PluginOrderOrder::getTypeName(2),
                0,
                null,
                PluginOrderOrder::getIcon(),
            );
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item::class === 'Preference') {
            $pref = new self();
            $id   = $pref->addDefaultPreference(Session::getLoginUserID());
            $pref->showForm($id);
        }

        return true;
    }
}
