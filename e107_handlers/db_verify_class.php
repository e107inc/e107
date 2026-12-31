<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Administration - DB Verify Class
 *
 * $URL: /cvs_backup/e107_0.8/e107_admin/db_verify.php,v $
 * $Revision: 12255 $
 * $Id: 2011-06-07 17:16:42 -0700 (Tue, 07 Jun 2011) $
 * $Author: e107coders $
 *
*/

if (!defined('e107_INIT')) { exit; }

e107::includeLan(e_LANGUAGEDIR.e_LANGUAGE.'/admin/lan_db_verify.php');


/**
 *
 */
class db_verify
{
	var $backUrl       = "";
	public $sqlFileTables = array();
	private $sqlDatabaseTables   = array();

	var $sqlLanguageTables = array();
	var $results = array();
	var $indices = array(); // array(0) - Issue?
	var $fixList = array();
	private $currentTable = null;
	private $internalError = false;
	
	var $fieldTypes = array('timestamp','time','datetime','year','tinyblob','blob',
							'mediumblob','longblob','tinytext','mediumtext','longtext','text','date', 'json');
							
	var $fieldTypeNum = array('bit','tinyint','smallint','mediumint','integer','int','bigint',
		'real','double','float','decimal','numeric','varchar','char','binary','varbinary','enum','set',
		'bool','boolean','character','nchar','dec','fixed',
		'char varying','character varying','nchar varying','nvarchar','double precision');
	
	var $modes = array(
			'missing_table'		=> 'create',
			'mismatch' 			=> 'alter',
			'missing_field'		=> 'insert',
			'missing_index' 	=> 'index',
			'mismatch_index' 	=> '', // TODO
		);
	
	var $errors = array();

	const cachetag = 'Dbverify';

	/** What the server says of a definition, not of a stored value */
	const KEY_TOO_LONG = 1071;
	const COLUMN_TOO_LONG = 1074;
	/**
	 * Setup
	 */
	function __construct()
	{

		$sql = e107::getDb();
		$sql->gen('SET SQL_QUOTE_SHOW_CREATE = 1');

		$this->backUrl = e_SELF;

		if(!deftrue('e_DEBUG') && $tmp = e107::getCache()->retrieve(self::cachetag, 15, true, true))
		{
			$this->sqlFileTables = e107::unserialize($tmp);

		}
		else
		{
			$this->sqlFileTables = $this->load();
			$data = e107::serialize($this->sqlFileTables,'json');
			e107::getCache()->set(self::cachetag,$data, true, true, true);
		}


		$this->sqlLanguageTables = $this->getSqlLanguages();

	//	$this->loadCreateTableData();
	}

	/**
	 * @return bool
	 */
	public function clearCache()
	{

		return e107::getCache()->clear(self::cachetag, true);

	}

	/**
	 * @return array
	 */
	private function load()
	{
		$mes = e107::getMessage();
		$pref = e107::getPref();

		$ret = array();

		$core_data = file_get_contents(e_CORE.'sql/core_sql.php');
		$ret['core'] = $this->getSqlFileTables($core_data);


		if(!empty($pref['e_sql_list']))
		{
			foreach($pref['e_sql_list'] as $path => $file)
			{
				$filename = e_PLUGIN.$path.'/'.$file.'.php';
				if(is_readable($filename))
				{
					$id = str_replace('_sql','',$file);
					$data = file_get_contents($filename);
					$this->currentTable = $id;
					$ret[$id] = $this->getSqlFileTables($data);
			      	unset($data);
				}
				else
				{
					$message = str_replace("[x]",$filename,DBVLAN_22);
			      	$mes->add($message, E_MESSAGE_WARNING);
				}
			}
		}

		return $ret;

	}


	/**
	 * Permissive field validation
	 */
	private function diffStructurePermissive($expected, $actual)
	{
		$expected['default'] = isset($expected['default']) ? $expected['default'] : '';
		$actual['default']   = isset($actual['default'])   ? $actual['default']   : '';

		if($expected['type'] === 'JSON') // Fix for JSON alias MySQL 5.7+
		{
			$expected['type'] = 'LONGTEXT';
		}

		// Permit actual text types that default to null even when
		// expected does not explicitly default to null
		if(0 === strcasecmp($expected['type'], $actual['type']) &&
		   1 === preg_match('/[A-Z]*TEXT/i', $expected['type']) &&
		   0 === strcasecmp($actual['default'], "DEFAULT NULL"))
		{
			$expected['default'] = $actual['default'];
		}

		if(isset($expected['null'], $actual['null']) && $expected['type'] !== 'TIMESTAMP' && $this->isReadToItsEnd($actual))
		{
			$expected = $this->withImpliedNull($expected);
			$actual = $this->withImpliedNull($actual);
		}

		// Loosely typed default value for numeric types
		if(1 === preg_match('/([A-Z]*INT|NUMERIC|DEC|FIXED|FLOAT|REAL|DOUBLE)/i', $expected['type']))
		{
			$expected['default'] = $this->withPlainNumber($expected['default']);
			$actual['default']   = $this->withPlainNumber($actual['default']);
		}

		/**
		 * Display width specification for integer data types was deprecated in MySQL 8.0.17
		 * @see https://dev.mysql.com/doc/relnotes/mysql/8.0/en/news-8-0-19.html
		 */
		if(1 === preg_match('/([A-Z]*INT)/i', $expected['type']))
		{
			$expected['value'] = '';
			$actual['value'] = '';
		}

		// Correct difference on CREATE TABLE statement between MariaDB and MySQL
		if(1 === preg_match('/(DATE|DATETIME|TIMESTAMP|TIME|YEAR)/i', $expected['default']))
		{
			$expected['default'] = preg_replace("/CURRENT_TIMESTAMP\(\)/i", 'CURRENT_TIMESTAMP', $expected['default']);
			$actual['default']   = preg_replace("/CURRENT_TIMESTAMP\(\)/i", 'CURRENT_TIMESTAMP', $actual['default']  );
		}

		if($expected['type'] === 'TIMESTAMP' && $actual['type'] === 'TIMESTAMP')
		{
			$expected = $this->withServersTimestamp($expected, $actual);
		}

		return array_diff_assoc($expected, $actual);
	}

	/**
	 * What a timestamp allows and holds when its definition doesn't say so depends on the server that made the table: an older one gives a timestamp that is NOT NULL the current time or a date of zeros.
	 *
	 * @param array $expected one of {@see db_verify::getFields()}
	 * @param array $actual
	 * @return array $expected, with what it leaves open taken from $actual
	 */
	private function withServersTimestamp($expected, $actual)
	{
		$automatic = "/^DEFAULT ('0000-00-00 00:00:00'|CURRENT_TIMESTAMP\S* ON UPDATE CURRENT_TIMESTAMP\S*)$/";

		if(empty($expected['null']))
		{
			$expected['null'] = $actual['null'];
			$expected['default'] = ($expected['default'] === '') ? $actual['default'] : $expected['default'];
		}
		elseif($expected['default'] === '' && $expected['null'] === 'NULL')
		{
			$expected['default'] = 'DEFAULT NULL';
		}
		elseif($expected['default'] === '' && preg_match($automatic, trim($actual['default'])))
		{
			$expected['default'] = $actual['default'];
		}

		return $expected;
	}
	
	/**
	 * Main Routine for checking and rendering results. 
	 */
	function verify()
	{
		if(!empty($_POST['runfix']))
		{
			$this->runFix($_POST['fix'], true);
		}

		if(!empty($_POST['verify_table']))
		{			
			$this->runComparison($_POST['verify_table']);
		}
		else
		{
			$this->renderTableSelect();
		}	

	}


	/**
	 * @param $fileArray
	 * @return void
	 */
	function runComparison($fileArray)
	{
		$mes = e107::getMessage();

		foreach($fileArray as $tab)
		{			
			$this->compare($tab);	
			foreach($this->sqlLanguageTables as $lng=>$lantab)
			{
				$this->compare($tab,$lng);
			}			
		}
				
		if($cnt = count($this->errors))
		{
			$message = str_replace("[x]",$cnt,DBVLAN_26); // Found [x] issues.
			$mes->add($message, E_MESSAGE_WARNING); 
			$this->renderResults($fileArray);
		}
		else
		{
			if($this->internalError === false)
			{
				$mes->addSuccess(DBLAN_111);
				$mes->addSuccess("<a class='btn btn-primary' href='".$this->backUrl."'>".LAN_BACK."</a>");
			}


			//$debug = "<pre>".print_r($this->results,TRUE)."</pre>";
			//$mes->add($debug,E_MESSAGE_DEBUG);	
			//$text .= "<div class='buttons-bar center'>".$frm->admin_button('back', DBVLAN_17, 'back')."</div>";
			echo $mes->render();
		//	$ns->tablerender("Okay",$mes->render().$text);
		}	
			
	}	
		
	//	$this->sqlTables = $this->sqlTableList();
		
	//	print_a($this->tables);
		// $this->renderTableSelect();
			
	//	print_a($field);
	//	print_a($match[2]);
		// echo "<pre>".$sql_data."</pre>";
	
	/**
	 * Check core tables and installed plugin tables
	 * @param $exclude - array of plugins to exclude. 
	 */
	function compareAll($exclude = null)
	{
		
		if(is_array($exclude))
		{
			foreach($exclude as $val)
			{
				unset($this->sqlFileTables[$val]);
			}
		}
		
		$dtables = array_keys($this->sqlFileTables);

		foreach($dtables as $tb)
		{
			$this->compare($tb);	
		}
			
		if(!empty($this->sqlLanguageTables)) // language tables. 
		{
			foreach($this->sqlLanguageTables as $lng=>$lantab) 
			{
				foreach($dtables as $tb)
				{
					$this->compare($tb,$lng);	
				}			
			}
		}

	}


	/**
	 * @param $selection
	 * @param $language
	 * @return false|void
	 */
	public function compare($selection, $language='')
	{

		$this->currentTable = $selection;

	//	var_dump($this->sqlFileTables[$selection]);

		if(!isset($this->sqlFileTables[$selection])) // doesn't have an SQL file.
		{
		// e107::getMessage()->addDebug("No SQL File for ".$selection);
			return false;
		}


		if(empty($this->sqlFileTables[$selection]['tables']))
		{
			//$this->internalError = true;
			e107::getMessage()->addDebug("Couldn't read table data for ".$selection);
			return false;
		}

		foreach($this->sqlFileTables[$selection]['tables'] as $key=>$tbl)
		{
			//$this->errors[$tbl]['_status'] = 'ok'; // default table status
					
			$rawSqlData = $this->getSqlData($tbl,$language);
			
			

			if($rawSqlData === false)
			{
				if($language) continue;
				
				
				
				$this->errors[$tbl]['_status'] = 'missing_table';
				$this->results[$tbl]['_file'] = $selection;
				// echo "missing table: $tbl";
				continue;
			}

		//	echo "<h4>RAW</h4>";
		//	print_a($rawSqlData);
					//	$this->currentTable = $tbl;v

			$sqlDataArr     = $this->getSqlFileTables($rawSqlData);

		//	echo "<h4>PARSED</h4>";
		//	print_a($sqlDataArr);

			$fileData['field']	= $this->getFields($this->sqlFileTables[$selection]['data'][$key]);
			$sqlData['field']	= $this->getFields($sqlDataArr['data'][0]);
			
			$fileData['index']	= $this->getIndex($this->sqlFileTables[$selection]['data'][$key]);
			$sqlData['index']	= $this->getIndex($sqlDataArr['data'][0]);


		/*		
			$debugA = print_r($fileFieldData,TRUE);	// Extracted Field Arrays	
			$debugA .= "<h2>Index</h2>";
			$debugA .= print_r($fileIndexData,TRUE);
			$debugB = print_r($sqlFieldData,TRUE); // Extracted Field Arrays	
			$debugB .= "<h2>Index</h2>";
			$debugB .= print_r($sqlIndexData,TRUE);
		*/
		
			$debugA = $this->sqlFileTables[$selection]['data'][$key];	// Extracted Raw Field Text
		//	$debugB = $rawSqlData;
			$debugB = $sqlDataArr['data'][0];	// Extracted Raw Field Text	
			
			if(isset($debugA) && (e_PAGE === 'db.php'))
			{
									
				$debug = "<table class='table table-bordered table-condensed'>
				<tr><td style='padding:5px;font-weight:bold'>FILE: ".$tbl." (key=".$key.")</td>
				<td style='padding:5px;font-weight:bold'>SQL: ".$tbl."</td>
				</tr>
				<tr><td style='width:50%'><pre>".$debugA."</pre></td>
				  <td style='width:50%'><pre>".$debugB."</pre></td></tr></table>";
				  		
				$mes = e107::getMessage();
				$mes->add($debug,E_MESSAGE_DEBUG);
			}
			
			if($language)
			{
			 	$tbl = "lan_".$language."_".$tbl;
			}
			
			$this->prepareResults($tbl, $selection, $sqlData, $fileData);

			unset($data);
			
		}
		

	}


	/**
	 * @param string $type fields|indices
	 * @return array
	 */
	public function getResults($type='fields')
	{
		if($type === 'indices')
		{
			return $this->indices;
		}

		return $this->results;

	}



	/**
	 * @param array $actual a column as {@see db_verify::getFields()} read it from the server, which says NOT NULL or names a default for every type but text, blob and JSON
	 * @return bool
	 */
	private function isReadToItsEnd($actual)
	{
		return $actual['null'] !== '' || $actual['default'] !== '' || preg_match('/TEXT|BLOB|JSON/', $actual['type']);
	}


	/**
	 * @param string $default of a column with a number, as {@see db_verify::getFields()} read it
	 * @return string `DEFAULT 0` for each of `DEFAULT '0.00'`, `DEFAULT 0000` and `DEFAULT FALSE`
	 */
	private function withPlainNumber($default)
	{
		$default = str_ireplace(array('DEFAULT FALSE', 'DEFAULT TRUE'), array('DEFAULT 0', 'DEFAULT 1'), $default);

		return preg_replace_callback("/DEFAULT '?(-?)0*(\d*)(?:\.(\d*?)0*)?'?(?![\w'.])/i", function($found)
		{
			$fraction = empty($found[3]) ? '' : '.'.$found[3];
			$number = ($found[2] === '' ? '0' : $found[2]).$fraction;

			return 'DEFAULT '.($number === '0' ? '' : $found[1]).$number;
		}, $default);
	}


	/**
	 * A column that allows NULL and names no default holds NULL by default, and one that counts up is NOT NULL. The server writes that out, a definition doesn't have to.
	 *
	 * @param array $column one of {@see db_verify::getFields()}
	 * @return array
	 */
	private function withImpliedNull($column)
	{
		if($column['default'] === 'AUTO_INCREMENT')
		{
			$column['null'] = 'NOT NULL';
		}
		elseif($column['null'] !== 'NOT NULL')
		{
			$column['null'] = 'NULL';
			$column['default'] = ($column['default'] === '') ? 'DEFAULT NULL' : $column['default'];
		}

		return $column;
	}


	/**
	 * @param string $tbl table name without prefix.
	 * @param string $selection 'core' OR plugin-folder name.
	 * @param array $sqlData ie. array('field'=>getFields($data), 'index'=>getFields($data));
	 * @param array $fileData ie. array('field'=>getFields($data), 'index'=>getFields($data));
	 * @todo Check for additional fields in SQL that should be removed.
	 * @todo Add support for MYSQL 5 table layout .eg. journal_id INT( 10 ) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY ,
	 */
	public function prepareResults($tbl, $selection, $sqlData, $fileData)
	{
				// Check field and index data
		foreach(['field', 'index'] as $type)
		{
			$results = 'results';

			if ($type === 'index')
			{
				 $results = 'indices';
			}

			foreach($fileData[$type] as $key => $value)
			{
				$this->{$results}[$tbl][$key]['_status'] = 'ok';

				if(!isset($sqlData[$type][$key]) || !is_array($sqlData[$type][$key]))
				{
					$this->errors[$tbl]['_status'] = 'error'; // table status
					$this->{$results}[$tbl][$key]['_status'] = "missing_$type"; // type status
					$this->{$results}[$tbl][$key]['_valid'] = $value;
					$this->{$results}[$tbl][$key]['_file'] = $selection;
				}
				elseif(count($diff = $this->diffStructurePermissive($value, $sqlData[$type][$key])))
				{
					$this->errors[$tbl]['_status'] = "mismatch_$type";
					$this->{$results}[$tbl][$key]['_status'] = 'mismatch';
					$this->{$results}[$tbl][$key]['_diff'] = $diff;
					$this->{$results}[$tbl][$key]['_valid'] = $value;
					$this->{$results}[$tbl][$key]['_invalid'] = $sqlData[$type][$key];
					$this->{$results}[$tbl][$key]['_file'] = $selection;
				}


			}

		}

		return null;

	}





	
	/**
	 * Compile Results into a complete list of Fixes that could be run without the need of a form selection. 
	 */
	function compileResults()
	{
		foreach($this->results as $tabs => $field)
		{
			$file = varset($this->results[$tabs]['_file']);
			$errorStatus = !empty($this->errors[$tabs]['_status']) ? $this->errors[$tabs]['_status'] : null;

			if($errorStatus === 'missing_table') // Missing Table
			{				
				$this->fixList[$file][$tabs]['all'][] = 'create';
			}					
			elseif($errorStatus !== null) // All Other Issues.. 
			{
				foreach($field as $k=>$f)
				{
					if($f['_status']=='ok') continue;
					$status = $f['_status'];
					if(!empty($this->modes[$status]))
					{
						$this->fixList[$f['_file']][$tabs][$k][] = $this->modes[$status];
					}
				}	
			}
		}
		
		// Index
		if(count($this->indices))
		{
			foreach($this->indices as $tabs => $field)
			{
				if(!empty($this->errors[$tabs]['_status']))
				{
					foreach($field as $k=>$f)
					{
						if($f['_status']=='ok') continue;
						$this->fixList[$f['_file']][$tabs][$k][] = $this->modes[$f['_status']];
					}	
				}				
			}		
		}


	}

	/** 
	 * Returns the number of errors
	 */
	public function errors()
	{
		return count($this->errors);	
	}


	/**
	 * @param $fileArray
	 * @return void
	 */
	function renderResults($fileArray=array())
	{
		
		$frm = e107::getForm();
		$ns = e107::getRender();
		$mes = e107::getMessage();
		
		$text = "
		<form method='post' action='".e_SELF."?".e_QUERY."'>
			<fieldset id='core-db-verify-results'>
				<legend id='core-db-verify-results-legend'>".DBVLAN_16."</legend>

				<table class='table adminlist'>
					<colgroup>
						<col style='width: 25%'></col>
						<col style='width: 25%'></col>
						<col style='width: 10%'></col>
						<col style='width: 30%'></col>
						<col style='width: 10%'></col>
					</colgroup>
					<thead>
						<tr>
							<th>".DBVLAN_4."</th>
							<th>".DBVLAN_5."</th>
							<th class='center'>".DBVLAN_6."</th>
							<th>".DBVLAN_7."</th>
							<th class='center last'>".DBVLAN_19."</th>
						</tr>
					</thead>
					<tbody>
		";
		
		$info = array(
			'missing_table'	=> DBVLAN_13,
			'mismatch'		=> DBVLAN_8,
			'missing_field'	=> DBVLAN_11,
			'ok'		    => ADMIN_TRUE_ICON,
			'missing_index'	=> DBVLAN_25,
		);
		
		
		foreach($this->results as $tabs => $field)
		{
					
			if($this->errors[$tabs]['_status'] === 'missing_table') // Missing Table
			{
				$text .= "
					<tr>
						<td>".$this->renderTableName($tabs)."</td>
						<td>&nbsp;</td>
						<td class='center middle error'>".$info[$this->errors[$tabs]['_status']]."</td>
						<td>&nbsp;</td>
						<td class='center middle autocheck e-pointer'>".$this->fixForm($this->results[$tabs]['_file'],$tabs, 'all', '', 'create') . "</td>
					</tr>
					";		
			}					
			elseif($this->errors[$tabs] != 'ok') // All Other Issues.. 
			{
				foreach($field as $k=>$f)
				{
					if($f['_status']=='ok') continue;
					
					$fstat = $info[$f['_status']];
				
					$text .= "
					<tr>
						<td>".$this->renderTableName($tabs)."</td>
						<td>".$k."&nbsp;</td>
						<td class='center middle error'>".$fstat."</td>
						<td>".$this->renderNotes($f)."&nbsp;</td>
						<td class='center middle autocheck e-pointer'>".$this->fixForm($f['_file'],$tabs, $k, $f['_valid'], $this->modes[$f['_status']]) . "</td>
					</tr>
					";	
				}	
			}
			
		}


		// Indices
		
	
		if(count($this->indices))
		{
			foreach($this->indices as $tabs => $field)
			{
						
				if($this->errors[$tabs] != 'ok')
				{
					foreach($field as $k=>$f)
					{
						if($f['_status']=='ok') continue;
						
						$fstat = $info[$f['_status']];
					
						$text .= "
						<tr>
							<td>".$this->renderTableName($tabs)."</td>
							<td>".$k."&nbsp;</td>
							<td class='center middle error'>".$fstat."</td>
							<td>".$this->renderNotes($f,'index')."&nbsp;</td>
							<td class='center middle autocheck e-pointer'>".$this->fixForm($f['_file'],$tabs, $k, $f['_valid'], $this->modes[$f['_status']]) . "</td>
						</tr>
						";	
					}	
				}
				
			}		
		}
		
	
		$text .= "
					</tbody>
				</table>
				<br/>
		";
		$text .= "
			<div class='buttons-bar right'>
				".$frm->admin_button('runfix', DBVLAN_21, 'execute', '', array('id'=>false))."
				".$frm->admin_button('check_all', 'jstarget:fix', 'action', LAN_CHECKALL, array('id'=>false))."
				".$frm->admin_button('uncheck_all', 'jstarget:fix', 'action', LAN_UNCHECKALL, array('id'=>false));

		foreach($fileArray as $tab)
		{
			$text .= $frm->hidden('verify_table[]',$tab);
		}

		$text .= "
			</div>
			
			</fieldset>
			</form>
		";
	
		
		$ns->tablerender(DBVLAN_23.SEP.DBVLAN_16, $mes->render().$text);
		
	}

	/**
	 * @param $tabs
	 * @return mixed|string
	 */
	function renderTableName($tabs)
	{
		
		if(strpos($tabs,"lan_") === 0)
		{
			list($tmp,$lang,$table) = explode("_",$tabs,3);
			return $table. " (".ucfirst($lang).")";
		}
		return $tabs;
	}


	/**
	 * @param $file
	 * @param $table
	 * @param $field
	 * @param $newvalue
	 * @param $mode
	 * @param $after
	 * @return string
	 */
	function fixForm($file, $table, $field, $newvalue, $mode, $after ='')
	{
		$frm = e107::getForm();
		$text = $frm->checkbox("fix[$file][$table][$field][]", $mode, false, array('id'=>false));
		
		return $text;
	}


	/**
	 * @param $data
	 * @param $mode
	 * @return string
	 */
	function renderNotes($data, $mode='field')
	{
		// return "<pre>".print_r($data,TRUE)."</pre>";
		
		$v = $data['_valid'];
		$i = $data['_invalid'];
		
		$valid = $this->toMysql($v,$mode);
        $invalid = $this->toMysql($i,$mode);
        
		$text = "";
		if($invalid)
		{
			$text .= "<strong>".DBVLAN_9."</strong>
				<div class='indent'>".$invalid."</div>";
		}
		
		$text .= "<strong>".DBVLAN_10."</strong>
			<div class='indent'>".$valid."</div>";
			
		return $text;
	}


	/**
	 * @param $data
	 * @param $mode
	 * @return string|void
	 */
	public function toMysql($data, $mode = 'field')
	{
		
		if(!$data) return;
		
		if($mode === 'index')
		{
			// print_a($data);
			if($data['type'])
			{
				//return $data['type']." (".$data['field'].");";
				// Check if index keyname exists and add backticks
				$keyname = (!empty($data['keyname']) ? " `".$data['keyname']."`" : "");
				return $data['type'] . $keyname . " (" . $data['field'] . ");";
			}
			else
			{
				return "INDEX `".$data['keyname']."` (".$data['field'].");";
			}
			
		}
		
		if(!in_array(strtolower($data['type']), $this->fieldTypes))
		{
			$length = ($data['value'] === '') ? '' : "(".$data['value'].")";
			$ret = $data['type'].$length." ".$data['attributes']." ".$data['null']." ".$data['default'];
			return trim($ret);
		}
		else
		{
			$ret = $data['type'];
			$ret .= (!empty($data['value']) && strpos($data['type'], 'TIME') !== false) ? "(".$data['value'].")" : '';
			$ret .= !empty($data['attributes']) ? " ".$data['attributes'] : '';
			$ret .= !empty($data['null']) ? " ".$data['null'] : '';
			$ret .= !empty($data['default']) ? " ".$data['default'] : '';

			return $ret;
		}
           
	}
	
	// returns the previous Field

	/**
	 * @param $array
	 * @param $cur
	 * @return int|mixed|string
	 */
	function getPrevious($array, $cur)
	{
		$fkeys = array_keys($array);
		$cur_key = array_search($cur, $fkeys);
		return @$fkeys[$cur_key - 1];
	}
	
	/**
	* get the key ID for the current table which is being Fixed. 
	*/ 
	function getId($tabl,$cur)
	{
		if(empty($tabl))
		{
			return null;
		}

		$key = array_flip($tabl);
		
		if(strpos($cur,"lan_") === 0) // language table adjustment.
		{
			list($tmp,$lang,$cur) = explode("_",$cur,3);
		}
		
		if(isset($key[$cur]))
		{
			return $key[$cur];
		} 

	}


	/**
	 * @param string $mode index|alter|insert|drop|create|indexdrop
	 * @param string $table eg. submitnews
	 * @param string $field eg. submitnews_id
	 * @param string $sqlFileData (after CREATE)  eg. dblog_id int(10) unsigned NOT NULL auto_increment, ..... KEY....
	 * @param string $engine MyISAM|InnoDB
	 * @return string SQL query
	 */
	function getFixQuery($mode, $table, $field, $sqlFileData, $engine = 'MyISAM' )
	{

		if(strpos($mode, 'index') === 0)
		{
			$fdata = $this->getIndex($sqlFileData);
			$newval = $this->toMysql($fdata[$field],'index');
		}
		elseif($mode !== 'create')
		{
			$fdata = $this->getFields($sqlFileData);
			$newval = $this->toMysql($fdata[$field]);
		}


		switch($mode)
		{
			case 'alter':
				$query = "ALTER TABLE `".MPREFIX.$table."` CHANGE `$field` `$field` $newval";
			break;

			case 'insert':
				$after = ($aft = $this->getPrevious($fdata,$field)) ? " AFTER `{$aft}`" : "";
				$query = "ALTER TABLE `".MPREFIX.$table."` ADD `$field` $newval{$after}";
			break;

			case 'drop':
				$query = "ALTER TABLE `".MPREFIX.$table."` DROP `$field`";
			break;

			case 'index':
				$newval = str_replace("PRIMARY", "PRIMARY KEY", $newval);
				$query = "ALTER TABLE `".MPREFIX.$table."` ADD ".$newval;
			break;

			case 'indexdrop':
				$query = "ALTER TABLE `".MPREFIX.$table."` DROP INDEX `$field`";
			break;

			case 'create':
				$query = "CREATE TABLE `".MPREFIX.$table."` (".$sqlFileData.") ENGINE=".$engine." DEFAULT CHARSET=utf8;";
			break;
		}


		return $query;
	}



	/**
	 * Fix tables
	 * FixArray eg. [core][table][field] = alter|create|index| etc. 
	 * @param array|string $fixArray
	 * @param bool $keepData leaves a column as it is, with a warning, where a stored value doesn't fit its new type or length. Rounding isn't noticed.
	 */
	function runFix($fixArray='', $keepData = false)
	{
		$mes  = e107::getMessage();
		$log = e107::getLog();
		
		if(!is_array($fixArray))
		{
			$fixArray = $this->fixList;	// Fix All	
		}
				
			
		foreach($fixArray as $j=>$file)
		{

			foreach($file as $table=>$val)
			{

				// $table is an attacker-controllable POST array key used in identifier position; reject non-identifiers.
				if(!preg_match('/^[A-Za-z0-9_]+$/', (string) $table))
				{
					continue;
				}

				$id = $this->getId($this->sqlFileTables[$j]['tables'],$table);
				$toFix = count($val);

				foreach($val as $field=>$fixes)
				{
					// $field is also a POST array key used in identifier position; reject non-identifiers.
					if(!preg_match('/^[A-Za-z0-9_]+$/', (string) $field))
					{
						continue;
					}

					foreach($fixes as $mode)
					{
						$before = ($keepData && $mode === 'alter') ? $this->getColumnDefinition($table, $field) : '';
						$open = $toFix;

						if($before && !$this->alterTypeKeepingData($table, $field, $this->sqlFileTables[$j]['data'][$id], $before))
						{
							continue;
						}

						$query = $this->getFixQuery($mode,$table,$field,$this->sqlFileTables[$j]['data'][$id],$this->sqlFileTables[$j]['engine'][$id]);


						// $mes->addDebug("Query: ".$query);		
						// continue;	


						if(e107::getDb()->gen($query) !== false)
						{
							$log->addDebug(defset('LAN_UPDATED', 'Updated').'  ['.$query.']');
							$toFix--;
						} 
						else 
						{
							$log->addWarning(defset('LAN_UPDATED_FAILED', 'Update Failed').'  ['.$query.']');
							$log->addWarning(e107::getDb()->getLastErrorText()); // PDO compatible.
							/*if(mysql_errno())
							{
								$log->addWarning('SQL #'.mysql_errno().': '.mysql_error());
							}*/
						}

						if($before && $toFix === $open && !$this->restoreColumn($table, $field, $before))
						{
							$log->addWarning("The column `".$field."` of the table `".MPREFIX.$table."` didn't get its old definition back, because the database refused that one, too. No value was emptied, but the column may be text now, and a number may be written in another way, for example 5 instead of 05.");
						}
					}	
				}

				if(empty($toFix))
				{
					unset($this->errors[$table], $this->fixList[$j][$table]); // remove from error list since we are using a singleton
				}
			}	//


		}

		$log->flushMessages("Database Table(s) Modified");
				
	}


	/**
	 * @param string $table name without the prefix
	 * @param string $field
	 * @return string the column's line in `SHOW CREATE TABLE`, with its name; '' when the table has no such column
	 */
	private function getColumnDefinition($table, $field)
	{
		$sql = e107::getDb();

		if(!$sql->gen('SHOW CREATE TABLE `'.MPREFIX.$table.'`'))
		{
			return '';
		}

		$row = $sql->fetch('num');

		return preg_match('/^\s*(`'.preg_quote($field, '/').'` .*?),?$/m', $row[1], $found) ? $found[1] : '';
	}


	/**
	 * @param array $column one of {@see db_verify::getFields()}
	 * @param string $before as {@see db_verify::getColumnDefinition()} returned it
	 * @return bool true when the type, the length and the sign stay, and only NULL or the default is to change
	 */
	private function hasSameType($column, $before)
	{
		$live = current($this->getFields($before."\n"));

		if(!$live || strpos($before, ' CHARACTER SET ') !== false)
		{
			return false;
		}

		$different = $this->diffStructurePermissive($column, $live);

		return !isset($different['type']) && !isset($different['value']) && !isset($different['attributes']);
	}


	/**
	 * A server that turns an ENUM or SET into a number, or a number into one, may take the place in the list for the value: `'1'` of `enum('0','1')` becomes 2.
	 *
	 * @param string $from the column's line, as {@see db_verify::getColumnDefinition()} returns it
	 * @param string $to type in capitals
	 * @return string[] the types that the values have to go through in between; a FLOAT as text has no more than six digits
	 */
	private function getTypesInBetween($from, $to)
	{
		$live = current($this->getFields($from."\n"));
		$lists = array('ENUM', 'SET');

		if(!$live || in_array($live['type'], $lists, true) === in_array($to, $lists, true) || preg_match('/CHAR|TEXT/', $live['type'].$to))
		{
			return array();
		}

		return ($live['type'] === 'FLOAT') ? array('DOUBLE', 'VARCHAR(64)') : array('VARCHAR(64)');
	}


	/**
	 * Puts the definition back that a column had before its repair was refused.
	 *
	 * @param string $table name without the prefix
	 * @param string $field
	 * @param string $before as {@see db_verify::getColumnDefinition()} returned it
	 * @return bool false when the server refused that, too
	 */
	private function restoreColumn($table, $field, $before)
	{
		$now = $this->getColumnDefinition($table, $field);

		if($now === $before)
		{
			return true;
		}

		$sql = e107::getDb();
		$mode = $sql->getMode();
		$old = current($this->getFields($before."\n"));
		$alter = "ALTER TABLE `".MPREFIX.$table."` CHANGE `$field` ";
		$types = $this->getTypesInBetween($now, $old['type']);
		$restored = true;
		$sql->gen("SET SESSION sql_mode = '".$mode.",STRICT_ALL_TABLES'");

		foreach($types as $type)
		{
			$restored = $restored && $sql->db_Query($alter."`$field` ".$type) !== false;
		}

		if(!$types && in_array($old['type'], array('ENUM', 'SET'), true))
		{
			$sql->gen("SET SESSION sql_mode = '".$mode."'");
		}

		$restored = $restored && $sql->db_Query($alter.$before) !== false;
		$sql->gen("SET SESSION sql_mode = '".$mode."'");

		return $restored;
	}


	/**
	 * Gives a column only its new type, length and sign, in strict mode: where the server finds that a stored value doesn't fit, it refuses, and the column stays as it was. NULL and the default are for the query that follows.
	 *
	 * @param string $table name without the prefix
	 * @param string $field
	 * @param string $sqlFileData as for {@see db_verify::getFixQuery()}
	 * @param string $before as {@see db_verify::getColumnDefinition()} returned it
	 * @return bool false when the server refused
	 */
	private function alterTypeKeepingData($table, $field, $sqlFileData, $before)
	{
		$columns = $this->getFields($sqlFileData);

		if(!isset($columns[$field]))
		{
			return true;
		}

		$column = $columns[$field];

		if($this->hasSameType($column, $before))
		{
			return true;
		}

		if($column['default'] !== 'AUTO_INCREMENT')
		{
			$column['null'] = ($column['type'] === 'TIMESTAMP') ? 'NULL' : '';
			$column['default'] = '';
		}

		$sql = e107::getDb();
		$log = e107::getLog();
		$mode = $sql->getMode();
		$alter = "ALTER TABLE `".MPREFIX.$table."` CHANGE `$field` `$field` ";
		$types = $this->getTypesInBetween($before, $column['type']);
		$types[] = $last = $this->toMysql($column);
		$refused = false;
		$sql->gen("SET SESSION sql_mode = '".$mode.",STRICT_ALL_TABLES'");

		foreach($types as $type)
		{
			$query = $alter.$type;

			if($sql->db_Query($query) === false)
			{
				$refused = $type !== $last || !in_array((int) $sql->getLastErrorNumber(), array(self::KEY_TOO_LONG, self::COLUMN_TOO_LONG), true);
				break;
			}
		}

		$reason = $sql->getLastErrorText();
		$sql->gen("SET SESSION sql_mode = '".$mode."'");

		if($refused)
		{
			$outcome = $this->restoreColumn($table, $field, $before)
				? 'was left as it is, and nothing stored in it was changed. The database refused the new type or length for this reason:'
				: 'holds the same values as before, but as text now, because the database refused the new type and then the old one, too. It refused the new type for this reason:';
			$log->addWarning("The column `".$field."` of the table `".MPREFIX.$table."` ".$outcome);
			$log->addWarning($reason.'  ['.$query.']');
		}

		return !$refused;
	}


	/**
	 * @param $sql_data
	 * @return array|false
	 */
	function getSqlFileTables($sql_data)
	{
		if(!$sql_data)
		{
			e107::getMessage()->addError("No SQL Data found in file");
			return false;
		}
		
		$ret = array();

		$sql_data = preg_replace("#\/\*.*?\*\/#mis", '', $sql_data);	// remove comments 
	//	echo "<h4>SqlData</h4>";
	//	print_a($sql_data);
	//	$regex = "/CREATE TABLE `?([\w]*)`?\s*?\(([\s\w\+\-_\(\),'\. `]*)\)\s*(ENGINE|TYPE)\s*?=\s?([\w]*)[\w =]*;/i";

	//	$regex = "/CREATE TABLE (?:IF NOT EXISTS )?`?([\w]*)`?\s*?\(([\s\w\+\-_\(\),:'\. `]*)\)\s*(ENGINE|TYPE)\s*?=\s?([\w]*)[\w =]*;/i";

		// also support non-alphanumeric chars.
	 	$regex = "/CREATE TABLE (?:IF NOT EXISTS )?`?([\w]*)`?\s*?\(([^;]*)\)\s*(ENGINE|TYPE)\s*?=\s?([\w]*)[\w =]*;/i";

		preg_match_all($regex,$sql_data,$match);

		$tables = array();
			
		foreach($match[1] as $c=>$k)
		{
			if(strpos($k,'e107_') === 0) // remove prefix if found in sql dump.
			{
				$k = (string) substr($k, 5);	
			}
			
			$tables[$c] = $k;		
		}		
				
				
		$ret['tables'] = $tables;

		$data = array();

		if(!empty($match[2])) // clean/trim data.
		{
			foreach($match[2] as $dat)
			{
				$dat = str_replace("\t", ' ', preg_replace('/^\t+/m', '', $dat));
				$data[] = trim($dat);
			}
		}

		$ret['data'] = $data;
		$ret['engine'] = $match[4];
		
		if(empty($ret['tables']))
		{
			e107::getMessage()->addDebug("Unable to parse ".$this->currentTable."_sql.php file data. Possibly missing a ';' at the end?");
			e107::getMessage()->addDebug(print_a($regex,true));
		}
		
		return $ret;
	}


	/**
	 * @param $data
	 * @param $print
	 * @return array
	 */
	function getFields($data, $print = false)
	{
		
		// Clean $data and add ` ` arond field-names - prevents issues when field == field-type. 
		$tmp = explode("\n", $this->withPlainLines($data));
		$newline = array();
		
		foreach($tmp as $line)
		{
			$line = trim($line);
			$newline[] = preg_replace("/^([^`A-Z\s][a-z_]*[0-9]?)/","`$1`", $line);
		}

		$data = implode("\n",$newline);
		// --------------------
		
		$mes = e107::getMessage();
			
	//	$regex = "/`?([\w]*)`?\s*?(".implode("|",$this->fieldTypes)."|".implode("|",$this->fieldTypeNum).")\s?(?:\([\s]?([0-9,]*)[\s]?\))?[\s]?(unsigned)?[\s]?.*?(?:(NOT NULL|NULL))?[\s]*(auto_increment|default .*)?[\s]?(?:PRIMARY KEY)?[\s]*?,?\s*?\n/im";
		$types = array_merge($this->fieldTypes, $this->fieldTypeNum);
		rsort($types);
		$text = "'(?:[^'\\\\]|''|\\\\.)*+'";
		$length = "\( ?([0-9][0-9, ]*|".$text."(?: ?, ?".$text.")*+) ?\)";
		$default = "DEFAULT (?:".$text."|[\w.\(:\)-]| (?!(?:NOT NULL|NULL|PRIMARY KEY|KEY|UNIQUE)\b|,|$))*+";
		$extras = "(?: ?(?:(?:PRIMARY |UNIQUE )?KEY\b|UNIQUE\b|COMMENT ".$text."))*+ ?";
		$regex = "/^`(\w+)` ?(".implode('|', $types).")\b ?(?:".$length.")? ?(unsigned\b)?(?:".$text."|[^'\n])*?(NOT NULL\b|NULL\b)?".$extras."(auto_increment|".$default.")?".$extras."(NOT NULL|NULL)?".$extras.",?$/im";


	//	echo $regex."<br /><br />";
	
		//	$regex = "/`?([\w]*)`?\s*(int|varchar|tinyint|smallint|text|char|tinyint) ?(?:\([\s]?([0-9]*)[\s]?\))?[\s]?(unsigned)?[\s]?.*?(NOT NULL|NULL)?[\s]*(auto_increment|default .*)?[\s]?,/i";		
		
	//	$regex = "/^\s*?`?([\w]*)`?\s*?(".implode("|",$this->fieldTypes)."|".implode("|",$this->fieldTypeNum).")\s?(?:\([\s]?([0-9,]*)[\s]?\))?[\s]?(unsigned)?[\s]?.*?(?:(NOT NULL|NULL))?[\s]*?(auto_increment|default [\w'\".-]*)?[\s]?(?:PRIMARY KEY)?[\s]*?,?\n/im";
	//$regex = "/^\s*?`?([\w]*)`?\s*?(date|time|timestamp|datetime|year|tinyblob|blob|mediumblob|longblob|tinytext|mediumtext|longtext|text|bit|tinyint|smallint|mediumint|integer|int|bigint|real|double|float|decimal|numeric|varchar|char|binary|varbinary|enum|set)\s?(?:\([\s]?([0-9,]*)[\s]?\))?[\s]?(unsigned)?[\s]*?(?:(NOT NULL|NULL))?[\s]*?(auto_increment|default [\w'\".-]*)?[\s]?(?:PRIMARY KEY)?[\s]*?,?\n/im";
	//	$mes->addDebug($regex);
	
	//$regex = "/^\s*?`?([\w]*)`?\s*?(date|time|timestamp|datetime|year|text|bit|tinyint|smallint|mediumint|integer|int|bigint|real|double|float|decimal|numeric|varchar|char|binary|varbinary|enum|set)\s?(?:\([\s]?([0-9,]*)[\s]?\))?[\s]?(unsigned)?[\s]*?(?:(NOT NULL|NULL))?[\s]*?(auto_increment|default [\w'.-]*)?[\s]?(?:PRIMARY KEY)?[\s]*?,?\n/i";
		
	//	echo "reg=".$regex;
		
		preg_match_all($regex,$data,$m);	
		
		$ret = array();
		
	 if($print) var_dump($regex, $m);
			
		foreach($m[1] as $k=>$val)
		{
			list($type, $value) = $this->typeAsTheServerWritesIt(strtoupper($m[2][$k]), trim($m[3][$k]));
			$m[5][$k] = $m[5][$k] ?: $m[7][$k];

			$ret[$val] = array(
				'type'			=> $type,
				'value'			=> $value,
				'attributes'	=> strtoupper($m[4][$k]),
				'null'			=> strtoupper($m[5][$k]),
				'default'		=> strtoupper($m[6][$k])
			);

			if(strpos($ret[$val]['type'], 'TIME') !== false && !preg_match('/^[1-6]$/', $ret[$val]['value']))
			{
				$ret[$val]['value'] = '';
			}
		}
		
		return $ret;
	}

	/**
	 * @param string $data as for {@see db_verify::getFields()}
	 * @return string the same with names in backticks, text in single quotes as the server writes it, one space between words, one line for a column and no comments
	 */
	private function withPlainLines($data)
	{
		$space = '(?:\h|\/\*.*?\*\/|(?:--(?=\s)|#)[^\n]*)++';

		$plain = preg_replace_callback('/`[^`\n]*`|(["\'])((?:(?!\1)[^\\\\]|\1\1|\\\\.)*+)\1|'.$space.'/s', function($found)
		{
			if($found[0][0] === '`')
			{
				return $found[0];
			}

			if(empty($found[1]))
			{
				return ' ';
			}

			$written = array('\\\\' => '\\\\', '\\%' => '\\\\%', '\\_' => '\\\\_', "\\'" => "''", '\\"' => '"', "'" => "''", $found[1].$found[1] => ($found[1] === '"') ? '"' : "''");

			return "'".strtr($found[2], $written)."'";
		}, $data);

		$plain = preg_replace(array("/\s*\n\s*,\s*/", "/(?<=[^,\s])\s*\n\s*/", "/,\s*\n\s*(?='|\d+ ?\))/"), array(",\n", ' ', ','), $plain);

		return preg_replace_callback('/^ ?(?:(PRIMARY|UNIQUE|KEY|INDEX|FULLTEXT|SPATIAL|CONSTRAINT|FOREIGN|CHECK)\b|(\w+))/im', function($found)
		{
			return isset($found[2]) ? '`'.$found[2].'`' : strtoupper($found[1]);
		}, $plain);
	}


	/**
	 * @param string $type in capitals, by any name that the server accepts
	 * @param string $value what stands in brackets behind it: a length, or the values of an ENUM or SET
	 * @return string[] both as the server writes them, for example `array('DECIMAL', '10,0')` for `DEC`
	 */
	private function typeAsTheServerWritesIt($type, $value)
	{
		$names = array('CHARACTER' => 'CHAR', 'NCHAR' => 'CHAR', 'CHAR VARYING' => 'VARCHAR', 'CHARACTER VARYING' => 'VARCHAR', 'NCHAR VARYING' => 'VARCHAR', 'NVARCHAR' => 'VARCHAR', 'DEC' => 'DECIMAL', 'FIXED' => 'DECIMAL', 'NUMERIC' => 'DECIMAL', 'INTEGER' => 'INT', 'REAL' => 'DOUBLE', 'DOUBLE PRECISION' => 'DOUBLE');
		$lengths = array('BIT' => '1', 'BINARY' => '1', 'CHAR' => '1', 'DECIMAL' => '10,0');

		if($type === 'BOOL' || $type === 'BOOLEAN')
		{
			return array('TINYINT', '1');
		}

		$type = isset($names[$type]) ? $names[$type] : $type;
		$value = (strpos($value, "'") === 0) ? preg_replace(array("/' ?, ?'/", "/ +(?=','|'$)/"), array("','", ''), $value) : str_replace(' ', '', $value);

		if($type === 'YEAR')
		{
			$value = '';
		}
		elseif($value === '' && isset($lengths[$type]))
		{
			$value = $lengths[$type];
		}
		elseif($type === 'DECIMAL' && strpos($value, ',') === false)
		{
			$value .= ',0';
		}

		return array($type, $value);
	}



	/**
	 * @param $data
	 * @param $print
	 * @return array
	 */
	function getIndex($data, $print = false)
	{
		$regex = "/(PRIMARY|UNIQUE|FULLTEXT|FOREIGN)?[\s]*?(INDEX|KEY)[\s]*(?:`?([\w]*)`?)?[\s]*?\(`?([\w]+)`?(?:\s*\(\d+\))?(?:\s*(ASC|DESC))?\)[\s]*,?/i";

		preg_match_all($regex,$data,$m);

		if (count($m) > 0)
		{
			unset($m[2]);
			$m = array_combine(range(0, count($m)-1), array_values($m));
		}
		$ret = array();
		
		if($print)
		{
			e107::getDebug()->log($m);
		}
		
		// Standard Detection Method.

		$fieldReplace = array("`"," ");


		foreach($m[3] as $k=>$val)
		{
			if(!$val) continue;
			$val = str_replace("`","",$val);

			$key = !empty($m[2][$k]) ? $m[2][$k] : $val;

			$ret[$key] = array(
				'type'		=> strtoupper($m[1][$k]),
				'keyname'	=> (!empty($m[2][$k])) ? str_replace("`","",$m[2][$k]) : str_replace("`","",$m[3][$k]),
				'field'		=> str_replace($fieldReplace,"",$m[3][$k])
			);
		}
		
		//Alternate Index detection method. 
		// eg.  `table_id` INT( 10 ) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY ,
		
		$regex = "/`?([\w]*)`? .*((?:AUTO_INCREMENT))\s?(PRIMARY|UNIQUE|FULLTEXT|FOREIGN)\s?KEY\s?,/i";
		preg_match_all($regex,$data,$m);
		
		foreach($m[1] as $k=>$val)
		{
			if(!$val) continue;
			
		    $ret[$val] = array(
				'type'		=> strtoupper($m[3][$k]),
				'keyname'	=> $m[1][$k],
				'field'		=> str_replace($fieldReplace,"",$m[1][$k])
			);	
		}

		if($print)
		{
			e107::getDebug()->log($ret);
		}

		return $ret;

	}


	/**
	 * @param $tbl
	 * @param $language
	 * @return false|string
	 */
	function getSqlData($tbl, $language='')
	{
		
		$mes = e107::getMessage();
		$prefix = MPREFIX;
		
		if($language)
		{
			if(!in_array($tbl,$this->sqlLanguageTables[$language]))
			{
				return FALSE;
			}

			$prefix .= "lan_".$language."_";
			// $mes->addDebug("<h2>Retrieving Language Table Data: ".$prefix . $tbl."</h2>"); 				
		}




		$sql = e107::getDb();

		if(!$sql->isTable($tbl))
		{
			$mes->addDebug('Missing table on db-verify: '.$tbl);
			return false;
		}


	//	mysql_query('SET SQL_QUOTE_SHOW_CREATE = 1');
		$qry = 'SHOW CREATE TABLE `' . $prefix . $tbl . "`";
		
		
	//	$z = mysql_query($qry);
		$z = $sql->gen($qry);
		if($z)
		{
		//	$row = mysql_fetch_row($z);
			$row = $sql->fetch('num');
			//return $row[1];

			return $row[1].';';
		}
		else
		{
			$mes->addDebug('Failed: '.$qry);
			$this->internalError = true;
			return FALSE;
		}
	
	}

	/**
	 * @return array
	 */
	function getSqlLanguages()
	{
		$sql = e107::getDb();
		$list = $sql->tables('lan');
		
		$array = array();
		
		foreach($list as $tb)
		{
			list($tmp,$lang,$table) = explode("_",$tb,3);
			$array[$lang][] = $table;
		}
		
		return $array;

	}


	/**
	 * @return void
	 */
	function renderTableSelect()
	{
		$frm = e107::getForm();
		$ns = e107::getRender();
		$mes = e107::getMessage();
		
		
		$text = "
		<form method='post' action='".e_SELF.(e_QUERY ? '?'.e_QUERY : '')."' id='core-db-verify-sql-tables-form'>
			<fieldset id='core-db-verify-sql-tables'>
				<legend>".DBVLAN_14."</legend>
				<table class='table table-striped' >
					<colgroup>
						<col style='width: 33%'></col>
						<col style='width: 33%'></col>
						<col style='width: 33%'></col>
					</colgroup>
					<thead>
						<tr>
							<th class='first form-inline' colspan='3'><label for='check-all-verify-jstarget-verify-table'>".$frm->checkbox_toggle('check-all-verify', 'verify_table', false )." ".LAN_CHECKALL.' | '.LAN_UNCHECKALL."</label></th>
						</tr>
					</thead>
					<tbody>
		";

		$c = 0;
		$plg = e107::getPlug();

		foreach(array_keys($this->sqlFileTables) as $t=>$x)
		{
			if($x !== 'core')
			{
				$plg->load($x);
				if(!$plg->getId()) // no data.
				{
					$plg->load($x.'_menu');// try menu folder.
				}

				$icon = $plg->getIcon();
				$name = $plg->getName();

			}
			else
			{
				$icon = E_16_E107;
				$name = LAN_CORE;
			}
			$text .= ($c === 0) ? "<tr>\n" : '';
			$text .= "<td title='".$x."'>".$frm->checkbox('verify_table['.$t.']', $x, false, array('label'=>$icon.' '.$name))."</td>";
			$text .= ($c === 2) ? "</tr>\n" : '';

			$c++;

			if($c > 2)
			{
				$c = 0;
			}

		}

		while (($c % 3) !== 0)
		{
			$text .= "<td>&nbsp;</td>\n";
			$text .= (($c+1) % 3 == 0) ? "</tr>" : "";
			$c++;
		}

	/*	if($c !== 2)
		{
			$add = (3 - $c) + 1;

			$text .= "<td>".$c."</td>";

			$text .= "</tr>";
		}*/
		
		$text .= "
					</tbody>
					</table>
						<div class='buttons-bar center'>
							".$frm->admin_button('db_verify', DBVLAN_15)."
							".$frm->admin_button('db_tools_back', LAN_BACK, 'back')."
						</div>
					</fieldset>
				</form>
		";
	
		$ns->tablerender(DBVLAN_23.SEP.DBVLAN_16, $mes->render().$text);
	}
	
	
}







