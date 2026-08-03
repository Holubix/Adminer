<?php

/** Select foreign key in edit form
* @link https://www.adminer.org/plugins/#use
* @author Jakub Vrana, https://www.vrana.cz/
* @license https://www.apache.org/licenses/LICENSE-2.0 Apache License, Version 2.0
* @license https://www.gnu.org/licenses/gpl-2.0.html GNU General Public License, version 2 (one or other)
* @edited Antonín Holub
*/
class AdminerEditForeign extends Adminer\Plugin {
	protected $limit;
	protected $displayColumns;
	protected $labelLength;

	function __construct($limit = 1000, $displayColumns = 3, $labelLength = 120) {
		$this->limit = $limit;
		$this->displayColumns = $displayColumns;
		$this->labelLength = $labelLength;
	}

	function editInput($table, $field, $attrs, $value) {
		static $foreignTables = array();
		static $values = array();
		$foreignKeys = &$foreignTables[$table];
		if ($foreignKeys === null) {
			$foreignKeys = Adminer\column_foreign_keys($table);
		}
		foreach ((array) $foreignKeys[$field["field"]] as $foreignKey) {
			if (count($foreignKey["source"]) == 1) {
				$target = $foreignKey["table"];
				$id = $foreignKey["target"][0];
				$options = &$values[$target][$id];
				if (!$options) {
					$options = array("" => "") + $this->foreignKeyOptions($target, $id, $field);
					if ($this->limit && count($options) - 1 > $this->limit) {
						return;
					}
				}
				return "<select$attrs>" . Adminer\optionlist($options, $value, true) . "</select>";
			}
		}
	}

	protected function foreignKeyOptions($target, $id, $field) {
		$idColumn = Adminer\idf_escape($id);
		$idExpression = (preg_match('~binary~', $field["type"]) ? "HEX($idColumn)" : $idColumn);
		$idAlias = "__adminer_fk_id";
		$columns = $this->foreignKeyDisplayColumns($target, $id);
		$select = "$idExpression AS " . Adminer\idf_escape($idAlias);
		foreach ($columns as $column) {
			$select .= ", " . Adminer\idf_escape($column);
		}
		$rows = Adminer\get_rows("SELECT $select FROM " . Adminer\table($target) . " ORDER BY 1" . ($this->limit ? " LIMIT " . ($this->limit + 1) : ""));
		$options = array();
		foreach ($rows as $row) {
			$key = $row[$idAlias];
			$label = $key;
			$details = array();
			foreach ($columns as $column) {
				if ($row[$column] !== null && $row[$column] !== "") {
					$details[] = "$column: " . $this->shortenLabel($row[$column]);
				}
			}
			if ($details) {
				$label .= " - " . implode(", ", $details);
			}
			$options[$key] = $label;
		}
		return $options;
	}

	protected function foreignKeyDisplayColumns($target, $id) {
		if (!$this->displayColumns) {
			return array();
		}
		$fields = Adminer\fields($target);
		$columns = array();
		foreach ($fields as $field) {
			if ($field["field"] != $id && preg_match('~char|text|enum|set|date|time|year~', $field["type"])) {
				$columns[] = $field["field"];
				if (count($columns) >= $this->displayColumns) {
					return $columns;
				}
			}
		}
		foreach ($fields as $field) {
			if ($field["field"] != $id && !preg_match('~blob|bytea|raw|file|binary~', $field["type"]) && !in_array($field["field"], $columns)) {
				$columns[] = $field["field"];
				if (count($columns) >= $this->displayColumns) {
					break;
				}
			}
		}
		return $columns;
	}

	protected function shortenLabel($value) {
		$value = preg_replace('~\s+~', ' ', (string) $value);
		return (strlen($value) > $this->labelLength ? substr($value, 0, $this->labelLength) . "..." : $value);
	}

	protected $translations = array(
		'cs' => array('' => 'Výběr cizího klíče v editačním formuláři'),
		'de' => array('' => 'Wählen Sie im Bearbeitungsformular den Fremdschlüssel aus'),
		'pl' => array('' => 'Wybierz klucz obcy w formularzu edycji'),
		'ro' => array('' => 'Selectați cheia străină în formularul de editare'),
		'ja' => array('' => '外部キーを編集フォームで選択'),
	);
}
