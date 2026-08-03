<?php

/** 
 * Adminer plugin that displays the first CHAR/VARCHAR/ENUM column of the foreign key
 *
 * @category Plugin
 * @link http://www.adminer.org/plugins/#use
 * @author Bruno VIBERT <http://www.netapsys.fr>
 * @modified by Peter Hostačný <hostacny.peter AT gmail.com>
 * @license http://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
 * @license http://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
 */
class AdminerDisplayForeignKeyName
{
    protected $limit;

    protected static $_valueCache = array();

    function __construct($limit = 0)
    {
        $this->limit = $limit;
    }

    /**
     * Get a cache entry
     */
    protected static function _getCache($key)
    {
        if (array_key_exists($key, self::$_valueCache)) {
            return self::$_valueCache[$key];
        }

        return false;
    }

    /**
     * Set a cache entry
     */
    protected static function _setCache($key, $value)
    {
        self::$_valueCache[$key] = $value;
    }


    /**
     * Render a foreign key value
     */
    function selectVal($val, $link, $field, $original)
    {
        $return = ($val === null ? "<i>NULL</i>" : (preg_match("~char|binary~", $field["type"]) && !preg_match("~var~", $field["type"]) ? "<code>$val</code>" : $val));
        if (preg_match('~blob|bytea|raw|file~', $field["type"]) && !Adminer\is_utf8($val)) {
            $return = Adminer\lang('%d byte(s)', strlen($original));
        } else {
            parse_str(substr($link, 1), $params);

            if (true == is_array($params) && true == array_key_exists('where', $params) && !preg_match("~var~", $field["type"])) {
                $where = array();
                foreach ($params['where'] as $param) {
                    if (!is_array($param)) {
                        return ($link ? "<a href='" . Adminer\h($link) . "'" . (Adminer\is_url($link) ? " rel='noreferrer'" : "") . ">$return</a>" : $return);
                    }

                    $where[] = join(' ', $param);
                }

                // Find the first char/varchar/enum field to display
                $fieldName = $this->displayField($params['select']);

                if (false !== $fieldName) {
                    $query  = sprintf('SELECT %s FROM %s WHERE %s LIMIT 1', Adminer\idf_escape($fieldName), Adminer\table($params['select']), join(' AND ', $where));

                    $return = self::_getCache(md5($query));
                    if (false === $return) {
                        $result = Adminer\connection()->query($query);
                        if ($result && $result->num_rows == 1) {
                            $row    = $result->fetch_assoc();
                            $value  = $row[$fieldName];

                            $return = $this->foreignKeyLabel($original, $value, true);
                            self::_setCache(md5($query), $return);
                        }
                    }
                }
            }
        }

        return ($link ? "<a href='" . Adminer\h($link) . "'" . (Adminer\is_url($link) ? " rel='noreferrer'" : "") . ">$return</a>" : $return);
    }

    /**
     * Render a searchable foreign key picker in edit/insert forms.
     */
    function editInput($table, $field, $attrs, $value)
    {
        static $values = array();

        $foreignKey = $this->foreignKey($table, $field["field"]);
        if (!$foreignKey) {
            return;
        }

        $target = $foreignKey["table"];
        $id = $foreignKey["target"][0];
        $cacheKey = "$target:$id";
        $options = &$values[$cacheKey];
        if (!$options) {
            $options = $this->foreignKeyOptions($target, $id, $field);
            if ($this->limit && count($options) > $this->limit) {
                return;
            }
        }

        $listId = "adminer-fk-" . md5("$table:$field[field]");
        $return = "<input$attrs value='" . Adminer\h($this->foreignKeyInputValue($target, $id, $field, $value)) . "' list='$listId' autocomplete='off'>";
        $return .= "<datalist id='$listId'>";
        foreach ($options as $option) {
            $return .= "<option value='" . Adminer\h($option) . "'>";
        }
        $return .= "</datalist>";

        return $return;
    }

    /**
     * Convert a typed foreign key label back to the referenced ID before save.
     */
    function processInput($field, $value, $function = "")
    {
        if ($function != "") {
            return;
        }

        $table = ($_GET["edit"] ?: $_GET["select"]);
        $foreignKey = $this->foreignKey($table, $field["field"]);
        if (!$foreignKey) {
            return;
        }

        $id = $this->foreignKeyIdFromInput($foreignKey["table"], $foreignKey["target"][0], $field, $value);
        if ($id === false) {
            return;
        }

        return Adminer\unconvert_field($field, Adminer\q($id));
    }

    protected function foreignKeyOptions($target, $id, $field)
    {
        $idColumn = Adminer\idf_escape($id);
        $idExpression = (preg_match('~binary~', $field["type"]) ? "HEX($idColumn)" : $idColumn);
        $idAlias = "__adminer_fk_id";
        $labelAlias = "__adminer_fk_label";
        $fieldName = $this->displayField($target);
        $select = "$idExpression AS " . Adminer\idf_escape($idAlias);
        if ($fieldName !== false) {
            $select .= ", " . Adminer\idf_escape($fieldName) . " AS " . Adminer\idf_escape($labelAlias);
        }

        $rows = Adminer\get_rows("SELECT $select FROM " . Adminer\table($target) . " ORDER BY 1" . ($this->limit ? " LIMIT " . ($this->limit + 1) : ""));
        $options = array();
        foreach ($rows as $row) {
            $labelValue = ($fieldName !== false ? $row[$labelAlias] : null);
            $options[] = $this->foreignKeyLabel($row[$idAlias], $labelValue);
        }
        return $options;
    }

    protected function foreignKey($table, $field)
    {
        static $foreignTables = array();

        $foreignKeys = &$foreignTables[$table];
        if ($foreignKeys === null) {
            $foreignKeys = Adminer\column_foreign_keys($table);
        }

        foreach ((array) $foreignKeys[$field] as $foreignKey) {
            if (count($foreignKey["source"]) == 1) {
                return $foreignKey;
            }
        }

        return null;
    }

    protected function displayField($table)
    {
        foreach (Adminer\fields($table) as $field) {
            if (true == in_array($field['type'], array('char', 'varchar', 'enum'))) {
                return $field['field'];
            }
        }
        return false;
    }

    protected function foreignKeyLabel($id, $value, $html = false)
    {
        if ($value === null || $value === "") {
            return ($html ? Adminer\h($id) : $id);
        }

        $length = (isset($_GET['text_length'])) ? (int) $_GET['text_length'] : 100;
        if (strlen($value) > $length) {
            $value = substr($value, 0, $length) . '...';
        }

        if ($html) {
            return sprintf('<strong>[%s]</strong> %s', Adminer\h($id), Adminer\h($value));
        }

        return sprintf('[%s] %s', $id, $value);
    }

    protected function foreignKeyInputValue($target, $id, $field, $value)
    {
        if ($value === null || $value === "") {
            return "";
        }

        $fieldName = $this->displayField($target);
        if ($fieldName === false) {
            return $value;
        }

        $query = "SELECT " . Adminer\idf_escape($fieldName) . " FROM " . Adminer\table($target) . " WHERE " . $this->foreignKeyWhere($id, $field, $value) . " LIMIT 1";
        $labelValue = Adminer\get_val($query);

        return ($labelValue === false ? $value : $this->foreignKeyLabel($value, $labelValue));
    }

    protected function foreignKeyIdFromInput($target, $id, $field, $value)
    {
        $value = trim($value);
        if ($value === "") {
            return false;
        }

        if (preg_match('~^\[([^\]]+)\]~', $value, $match)) {
            $value = $match[1];
        }

        if ($this->looksLikeForeignKeyId($target, $id, $value)) {
            $idQuery = "SELECT " . Adminer\idf_escape($id) . " FROM " . Adminer\table($target) . " WHERE " . $this->foreignKeyWhere($id, $field, $value) . " LIMIT 1";
            $foundId = Adminer\get_val($idQuery);
            if ($foundId !== false) {
                return $foundId;
            }
        }

        $fieldName = $this->displayField($target);
        if ($fieldName === false) {
            return false;
        }

        $labelQuery = "SELECT " . Adminer\idf_escape($id) . " FROM " . Adminer\table($target) . " WHERE " . Adminer\idf_escape($fieldName) . " = " . Adminer\q($value) . " ORDER BY " . Adminer\idf_escape($id) . " LIMIT 1";
        return Adminer\get_val($labelQuery);
    }

    protected function looksLikeForeignKeyId($target, $id, $value)
    {
        $fields = Adminer\fields($target);
        $field = $fields[$id];
        if ($field && preg_match('~' . Adminer\number_type() . '~', $field["type"])) {
            return is_numeric($value);
        }

        return true;
    }

    protected function foreignKeyWhere($id, $field, $value)
    {
        $idColumn = Adminer\idf_escape($id);
        if (preg_match('~binary~', $field["type"])) {
            return "HEX($idColumn) = " . Adminer\q($value);
        }
        return "$idColumn = " . Adminer\q($value);
    }
}
