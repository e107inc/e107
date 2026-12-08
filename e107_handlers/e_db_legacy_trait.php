<?php
/**
 * Created by PhpStorm.
 * Date: 2/8/2019
 * Time: 12:13 PM
 */


	/**
	 * Legacy e107 database methods
	 * Trait e_db_legacy
	 */
	trait e_db_legacy
	{

		/**
		 * @param $table
		 * @param $fields
		 * @param $arg
		 * @param $mode
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return false|int
		 */
		public function db_Select($table, $fields = '*', $arg = '', $mode = 'default', $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Select() is deprecated.</b> Use $sql->select() or $sql->retrieve() instead.', E_USER_DEPRECATED);
			return $this->select($table, $fields, $arg, $mode !== 'default', $debug, $log_type, $log_remark);
		}


		/**
		 * @param $tableName
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return bool|int|PDOStatement
		 */
		public function db_Insert($tableName, $arg, $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Insert() is deprecated.</b> Use $sql->insert() instead.', E_USER_DEPRECATED);

			return $this->insert($tableName, $arg, $debug, $log_type, $log_remark);
		}

		/**
		 * @param $tableName
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return bool|int|PDOStatement
		 */
		function db_Update($tableName, $arg, $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Update() is deprecated.</b> Use $sql->update() instead.', E_USER_DEPRECATED);

			return $this->update($tableName, $arg, $debug, $log_type, $log_remark);
		}


		/**
		 * @return void
		 */
		public function db_Close()
		{
			$this->close();
		}


		/**
		 * @param $type
		 * @return array|bool
		 */
		public function db_Fetch($type = null)
		{
			trigger_error('<b>$sql->db_Fetch() is deprecated.</b> Use $sql->fetch() instead.', E_USER_DEPRECATED);

			return $this->fetch($type);
		}


		/**
		 * @param $table
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return false|int
		 */
		public function db_Delete($table, $arg = '', $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Delete() is deprecated.</b> Use $sql->delete() instead.', E_USER_DEPRECATED);

			return $this->delete($table, $arg, $debug, $log_type, $log_remark);
		}


		/**
		 * @param $table
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return bool|int|PDOStatement
		 */
		function db_Replace($table, $arg, $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Replace() is deprecated.</b> Use $sql->replace() instead.', E_USER_DEPRECATED);

			return $this->replace($table, $arg, $debug, $log_type, $log_remark);
		}


		/**
		 * @param $table
		 * @param $fields
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return false|int
		 */
		function db_Count($table, $fields = '(*)', $arg = '', $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Count is deprecated.</b> Use $sql->count() instead.', E_USER_DEPRECATED);
			return $this->count($table, $fields, $arg, $debug, $log_type, $log_remark);
		}


		/**
		 * @return int
		 */
		function db_Rows()
		{
			return $this->rowCount();
		}


		/**
		 * @param $query
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return bool|int
		 */
		public function db_Select_gen($query, $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_Select_gen() is deprecated.</b> Use $sql->gen() instead.', E_USER_DEPRECATED);
			return $this->gen($query, $debug, $log_type, $log_remark);
		}


		/**
		 * @param $table
		 * @param $language
		 * @return bool
		 */
		public function db_Table_exists($table, $language='')
		{
			return $this->isTable($table, $language);
		}


		/**
		 * @param $mode
		 * @return array|array[]
		 */
		public function db_TableList($mode='all')
		{
			return $this->tables($mode);
		}


		/**
		 * @param $table
		 * @param $fieldid
		 * @param $key
		 * @param $retinfo
		 * @return array|bool
		 */
		function db_Field($table, $fieldid = "", $key = "", $retinfo = false)
		{
			return $this->field($table, $fieldid, $key, $retinfo);
		}


		/**
		 * @param $fields
		 * @param $amount
		 * @param $maximum
		 * @param $ordermode
		 * @return array
		 */
		function db_getList($fields = 'ALL', $amount = false, $maximum = false, $ordermode=false)
		{
			return $this->rows($fields, $amount, $maximum, $ordermode);
		}


		/**
		 * @param $table
		 * @param $multiple
		 * @return array|false|string
		 */
		function db_IsLang($table, $multiple=false)
		{
			trigger_error('<b>$sql->db_IsLang() is deprecated.</b> Use $sql->hasLanguage() instead.', E_USER_DEPRECATED);

			return $this->hasLanguage($table, $multiple);
		}


		/**
		 * @param $mySQLserver
		 * @param $mySQLuser
		 * @param $mySQLpassword
		 * @param $mySQLdefaultdb
		 * @param $newLink
		 * @param $mySQLPrefix
		 * @return bool|string
		 */
		public function db_Connect($mySQLserver, $mySQLuser, $mySQLpassword, $mySQLdefaultdb, $newLink = false, $mySQLPrefix = MPREFIX)
		{
			if(!$this->connect($mySQLserver, $mySQLuser, $mySQLpassword, $newLink))
			{
				return 'e1';
			}

			if (!$this->database($mySQLdefaultdb,$mySQLPrefix))
			{
				return 'e2';
			}

			return true;
		}

		/**
		 * @param $table
		 * @param $vars
		 * @param $arg
		 * @param $debug
		 * @param $log_type
		 * @param $log_remark
		 * @return bool|int|PDOStatement
		 */
		public function db_UpdateArray($table, $vars=array(), $arg='', $debug = false, $log_type = '', $log_remark = '')
		{
			trigger_error('<b>$sql->db_UpdateArray() is deprecated.</b> Use $sql->update() with "WHERE" instead.', E_USER_DEPRECATED);

			$vars['WHERE'] = str_replace('WHERE', '', $arg);

			return $this->update($table,$vars,$debug,$log_type,$log_remark);
		}

		/**
		 * @deprecated
		 * @param        $table
		 * @param string $fields
		 * @param string $args
		 * @return mixed
		 */
		public function db_CopyRow($table, $fields = '*', $args='')
		{
			trigger_error('<b>$sql->db_CopyRow() is deprecated.</b>Use $sql->copyRow() instead.', E_USER_DEPRECATED); // NO LAN

			return $this->copyRow($table,$fields,$args);
		}

		/**
		 * @param $oldtable
		 * @param $newtable
		 * @param $drop
		 * @param $data
		 * @return bool
		 */
		public function db_CopyTable($oldtable, $newtable, $drop = false, $data = false)
		{
			return $this->copyTable($oldtable, $newtable, $drop, $data);
		}


		/**
		 * @param $table
		 * @param $prefix
		 * @param $retinfo
		 * @return array|bool
		 */
		public function db_FieldList($table, $prefix = '', $retinfo = FALSE)
		{
			return $this->fields($table, $prefix, $retinfo);
		}

		/**
		 * @return void
		 */
		public function db_ResetTableList()
		{
			return $this->resetTableList();

		}

		/**
		 * @return int
		 */
		public function db_QueryCount()
		{
			return $this->queryCount();
		}

		/**
		 * @param $log_type
		 * @param $log_remark
		 * @param $log_query
		 * @return void
		 */
		public function db_Write_log($log_type = '', $log_remark = '', $log_query = '')
		{
			$this->log($log_type, $log_remark, $log_query);
		}

		/**
		 * @param $mode
		 * @return void
		 */
		public function db_SetErrorReporting($mode)
		{
			$this->setErrorReporting($mode);
		}


		/**
		 * @param $sMarker
		 * @return bool|true|null
		 */
		public function db_Mark_Time($sMarker)
		{
			return $this->markTime($sMarker);
		}

		/**
		 * @deprecated 2.1.9 Used only to provide $mySQLaccess to other instances of e_db_mysql scattered around
		 * @return PDO
		 */
		public function get_mySQLaccess()
		{
			return $this->mySQLaccess;
		}

	}

	/**
	 * Identifier validation shared by both database backends
	 * Trait e_db_identifier
	 */
	trait e_db_identifier
	{

		/**
		 * Answers whether a caller-supplied identifier may be interpolated into SQL, matching the whole subject including a trailing newline, and refusing rather than trimming so the validated bytes are the ones the statement carries.
		 *
		 * @param string $name
		 * @param bool $allowDot true to also accept the database.name form
		 * @return string|false the name, or false on violation
		 */
		protected function _safeIdentifier($name, $allowDot = false)
		{
			if(!is_string($name) && !is_numeric($name))
			{
				return false;
			}

			$name = (string) $name;

			$pattern = $allowDot ? '/^[A-Za-z0-9_]+(\.[A-Za-z0-9_]+)?$/D' : '/^[A-Za-z0-9_]+$/D';

			return preg_match($pattern, $name) ? $name : false;
		}

		/**
		 * Refuses a table name {@see e_db_identifier::_safeIdentifier()} rejected, recording the -1 that getLastErrorNumber() reports for a failure raised without asking the server.
		 *
		 * @param string $method
		 * @return bool false, so a caller can return it directly
		 */
		protected function _refuseIdentifier($method)
		{
			$this->mySQLlastErrNum = -1;
			$this->mySQLlastErrText = $method.'() invalid table identifier';

			return false;
		}
	}

	/**
	 * Field-type conversion shared by both database backends
	 * Trait e_db_field_type
	 */
	trait e_db_field_type
	{
		/**
		 * Whether a todb value is stored as '': null, false or '', and never a zero, which PHP before 8 compares loosely equal to ''.
		 *
		 * @param mixed $fieldValue
		 * @return bool
		 */
		private static function isBlankForTodb($fieldValue)
		{
			return $fieldValue === null || $fieldValue === false || $fieldValue === '';
		}
	}

	/**
	 * Table listing shared by both database backends
	 * Trait e_db_table_list
	 */
	trait e_db_table_list
	{
		/**
		 * The names of the tables under this connection's prefix, with the prefix cut off; a database-qualified prefix is matched without its qualifier.
		 *
		 * @param string $language '' for every table, or a language whose lan_<language>_* tables to list
		 * @return array names; for a language not yet cached, array(language => names)
		 */
		private function _getTableList($language='')
		{
			if($language && isset($this->mySQLtableListLanguage[$language]))
			{
				return $this->mySQLtableListLanguage[$language];
			}

			if(!$language && $this->mySQLtableList)
			{
				return $this->mySQLtableList;
			}

			$prefix = $this->mySQLPrefix;

			if(($dot = strrpos($prefix, '.')) !== false)
			{
				$prefix = (string) substr($prefix, $dot + 1);
			}

			$database = !empty($this->mySQLdefaultdb) ? " FROM `".$this->mySQLdefaultdb."`" : '';
			$start = $language ? $prefix.'lan_'.strtolower($language) : $prefix;
			$tables = array();

			if($this->db_Query('SHOW TABLES'.$database." LIKE '".$this->escape(addcslashes($start, '\\%_').'%')."'"))
			{
				while($row = $this->fetch('num'))
				{
					$tables[] = (string) substr($row[0], strlen($prefix));
				}
			}

			return $language ? array($language => $tables) : $tables;
		}
	}

	/**
	 * Parent/child tree ordering shared by both database backends
	 * Trait e_db_tree
	 */
	trait e_db_tree
	{
		/**
		 * Return a sorted parent/child tree with an optional where clause: every row the clause
		 * admits, in depth-first order, with the sort key as _treesort and the level as _depth.
		 * The order is computed in PHP from one read of the id, parent and order columns and
		 * joined back as literal rows, so the account needs nothing beyond SELECT on the table.
		 * @param string $table Name of table (without the prefix)
		 * @param string $parent Name of the parent field
		 * @param string $pid  Name of the primary id
		 * @param string $order Name of the order field.
		 * @param string $where (Optional) where condition. Caller-supplied SQL: never place user input here.
		 * @return boolean | integer row count, the rows readable with fetch(); false on error
		 */
		public function selectTree($table, $parent, $pid, $order, $where=null)
		{

			if(empty($table) || empty($parent) || empty($pid))
			{
				$this->mySQLlastErrText = "missing variables in sql->selectTree()";
				return false;
			}

			if(($table = $this->_safeIdentifier($table)) === false
				|| ($parent = $this->_safeIdentifier($parent, true)) === false
				|| ($pid = $this->_safeIdentifier($pid, true)) === false
				|| ($order = $this->_safeIdentifier($order, true)) === false)
			{
				return $this->_refuseIdentifier(__FUNCTION__);
			}

			if($this->gen("SELECT ".$pid." AS id, ".$parent." AS parent, ".$order." AS ordering FROM `#".$table."` ") === false)
			{
				return false;
			}

			$nodes = array();

			while($row = $this->fetch())
			{
				$nodes[(int) $row['id']] = array('parent' => $row['parent'], 'order' => $row['ordering']);
			}

			if(!class_exists('e107\\Database\\TreeOrder'))
			{
				require_once(e_HANDLER.'Database/TreeOrder.php');
			}

			$arms = array();

			foreach(\e107\Database\TreeOrder::positions($nodes) as $id => $position)
			{
				$arms[] = "SELECT ".(int) $id." AS _treeid, '".$position['sort']."' AS _treesort, ".(int) $position['depth']." AS _depth";
			}

			$tree = count($arms) > 0
				? "(".implode(" UNION ALL ", $arms).")"
				: "(SELECT NULL AS _treeid, NULL AS _treesort, NULL AS _depth LIMIT 0)";

			$qry = "SELECT SQL_CALC_FOUND_ROWS `#".$table."`.*, _tree._treesort, _tree._depth FROM `#".$table."` INNER JOIN ".$tree." AS _tree ON _tree._treeid = ".$pid." ";

			if($where !== null && $where !== '')
			{
				$qry .= "WHERE ".$where." ";
			}

			$qry .= "ORDER BY _tree._treesort";

			return $this->gen($qry);
		}
	}
