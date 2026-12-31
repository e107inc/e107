<?php
/*
* e107 website system
*
* Copyright (c) 2008-2009 e107 Inc (e107.org)
* Released under the terms and conditions of the
* GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
*
* Custom Featurebox install/uninstall/update routines
*
* $Source: /cvs_backup/e107_0.8/e107_plugins/featurebox/featurebox_setup.php,v $
* $Revision$
* $Date$
* $Author$
*
*/

use e107\Database\Schema\Column;
use e107\Database\SqlFragment;

if (!defined('e107_INIT')) { exit; }

class featurebox_setup
{
/*	
 	function install_pre($var)
	{
		// print_a($var);
		// echo "custom install 'pre' function<br /><br />";
	}
*/
	/**
	 * Loads the names of the default categories, which nothing has loaded when an install or update runs.
	 *
	 * @return void
	 */
	private function loadLan()
	{
		e107::includeLan(e_PLUGIN.'featurebox/languages/'.e_LANGUAGE.'_admin_featurebox.php');
	}

	function install_post($var)
	{
		$this->loadLan();
		$mes = e107::getMessage();
		
		$e107_featurebox_category = array(
 			array('fb_category_id'=> 1,'fb_category_title'=>FBLAN_35,'fb_category_sef'=>'bootstrap3_carousel','fb_category_icon'=>'','fb_category_template'=>'bootstrap3_carousel','fb_category_random'=>'0','fb_category_class'=>'0','fb_category_limit'=>'0','fb_category_parms'=>''),
			array('fb_category_id'=> 2,'fb_category_title'=>FBLAN_36,'fb_category_sef'=>'bootstrap_tabs','fb_category_icon'=>'','fb_category_template'=>'bootstrap_tabs','fb_category_random'=>'0','fb_category_class'=>'0','fb_category_limit'=>'0','fb_category_parms'=>''),
			array('fb_category_id'=> 3,'fb_category_title'=>FBLAN_34,'fb_category_sef'=>'unassigned','fb_category_icon'=>'','fb_category_template'=>'unassigned','fb_category_random'=>'0','fb_category_class'=>'255','fb_category_limit'=>'0','fb_category_parms'=>'')
		);
		
		$count = 0;
		foreach($e107_featurebox_category as $insert)
		{
			$count = $this->insertTypedRow(e107::getDb(), 'featurebox_category', $insert) ? $count + 1 : $count;
		}
		
	
		$status = ($count == 3) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR; 
		
		$mes->add(LAN_DEFAULT_TABLE_DATA." <strong>featurebox_category</strong>", $status);
		
		if($status)
		{
			$e107_featurebox = array(
			  array('fb_id'=>'4','fb_title'=>'Slide 1','fb_text'=>'Default Message - this is the default','fb_mode'=>'0','fb_class'=>'0','fb_rendertype'=>'0','fb_template'=>'bootstrap_carousel_default','fb_order'=>'3','fb_image'=>'','fb_imageurl'=>'','fb_category'=>'1'),
			  array('fb_id'=>'6','fb_title'=>'Slide 2','fb_text'=>'Suspendisse ac dui purus. Cras eleifend, velit sed dapibus pharetra, elit dolor mattis tellus, ac luctus nisi massa at ligula. Ut sagittis, neque consequat elementum convallis, lorem nulla molestie arcu, eu rutrum velit quam at metus! Nullam eu eleifend magna. Praesent eget leo felis, vel euismod nibh. Morbi sem eros, pellentesque eu scelerisque id, pretium id enim. Mauris aliquet molestie dui vel ultricies. Etiam consequat quam sed tellus facilisis sollicitudin. Vivamus malesuada iaculis metus.
			','fb_mode'=>'0','fb_class'=>'0','fb_rendertype'=>'0','fb_template'=>'bootstrap_carousel_left','fb_order'=>'4','fb_image'=>'','fb_imageurl'=>'','fb_category'=>'1'),
			  array('fb_id'=>'10','fb_title'=>'Slide 3','fb_text'=>'Suspendisse ac dui purus. Cras eleifend, velit sed dapibus pharetra, elit dolor mattis tellus, ac luctus nisi massa at ligula. Ut sagittis, neque consequat elementum convallis, lorem nulla molestie arcu, eu rutrum velit quam at metus! Nullam eu eleifend magna. Praesent eget leo felis, vel euismod nibh. Morbi sem eros, pellentesque eu scelerisque id, pretium id enim. Mauris aliquet molestie dui vel ultricies. Etiam consequat quam sed tellus facilisis sollicitudin. Vivamus malesuada iaculis metus.
			','fb_mode'=>'0','fb_class'=>'0','fb_rendertype'=>'0','fb_template'=>'bootstrap_carousel_right','fb_order'=>'4','fb_image'=>'','fb_imageurl'=>'','fb_category'=>'1')
			);
			
			foreach($e107_featurebox as $qry)
			{
				$status = $this->insertTypedRow(e107::getDb('sql2'), 'featurebox', $qry) ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR;
			}

			$mes->add(LAN_DEFAULT_TABLE_DATA." <strong>featurebox</strong>", $status);
		}
		else 
		{
			$mes->addError(LAN_DEFAULT_TABLE_DATA);
		}
		
	}
/*	
	function uninstall_options()
	{
	
	}


	function uninstall_post($var)
	{
		// print_a($var);
	}
*/	

	function upgrade_required()
	{	
		if(!e107::getDb()->isTable('featurebox_category'))
		{
			return true; // true to trigger an upgrade alert, and false to not. 	
		}
		
	}
	

	function upgrade_pre($var)
	{
		// DDL through the schema builder: createTableRaw() owns the CREATE TABLE
		// envelope (fail-closed table identifier + ENGINE option) while the static
		// column/key block rides through as a vouched SqlFragment fragment.
		e107::getDb()->schema()->createTableRaw('featurebox_category', SqlFragment::raw("
		  `fb_category_id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
		  `fb_category_title` varchar(200) NOT NULL DEFAULT '',
		  `fb_category_sef` varchar(200) NOT NULL DEFAULT '',
		  `fb_category_icon` varchar(255) NOT NULL DEFAULT '',
		  `fb_category_template` varchar(50) NOT NULL DEFAULT 'default',
		  `fb_category_random` tinyint(1) unsigned NOT NULL DEFAULT '0',
		  `fb_category_class` smallint(5) NOT NULL DEFAULT '0',
		  `fb_category_limit` tinyint(3) unsigned NOT NULL DEFAULT '1',
		  `fb_category_parms` text NOT NULL,
		  `fb_category_fields` mediumtext,
		  PRIMARY KEY (`fb_category_id`)
		"), array('engine' => 'MyISAM'));
	}




	function upgrade_post($var)
	{
		$sql = e107::getDb();

		$this->adoptCategorySefs($sql);

		if(!$sql->select('featurebox_category', 'fb_category_id', "fb_category_template='unassigned'"))
		{
			$this->loadLan();

			$query = array();
			$query['fb_category_id'] = 0;
			$query['fb_category_title'] = FBLAN_34;
			$query['fb_category_sef'] = 'unassigned';
			$query['fb_category_template'] = 'unassigned';
			$query['fb_category_random'] = 0;
			$query['fb_category_class'] = e_UC_NOBODY;
			$query['fb_category_limit'] = 0;
			
			$inserted = $this->insertTypedRow($sql, 'featurebox_category', $query);
			$status = $inserted ? E_MESSAGE_SUCCESS : E_MESSAGE_ERROR; 
			e107::getMessage()->add(LAN_DEFAULT_TABLE_DATA." <strong>featurebox_category</strong>", $status);
			if($sql->getLastErrorNumber())
			{
				e107::getMessage()->addDebug($sql->getLastErrorText().'<br /><pre>'.$sql->getLastQuery().'</pre>');
			}
		}
	}

	/**
	 * Give every category the sef that {FEATUREBOX|x} now resolves, and release the
	 * template so a second category can share it.
	 *
	 * db_verify adds a column the schema file gained but never fills it, and never
	 * drops an index the file stopped declaring, so both halves are done here.
	 * Idempotent: each step is skipped once the database already reflects it.
	 *
	 * @param e_db $sql
	 * @return void
	 */
	private function adoptCategorySefs($sql)
	{
		if(!$sql->isTable('featurebox_category'))
		{
			return;
		}

		$schema = $sql->schema();

		if(!$this->hasNamed($schema->getColumns('featurebox_category'), 'Field', 'fb_category_sef'))
		{
			$schema->addColumn(
				'featurebox_category',
				'fb_category_sef',
				Column::define('VARCHAR', 200)->notNull()->defaultValue(''),
				'fb_category_title'
			);
		}

		$sql->createQueryBuilder()->update('featurebox_category')
			->setColumn('fb_category_sef', 'fb_category_template')
			->where('fb_category_sef', '')
			->execute();

		if($this->hasNamed($schema->getIndexes('featurebox_category'), 'Key_name', 'fb_category_template'))
		{
			$schema->dropIndex('featurebox_category', 'fb_category_template');
		}
	}

	/**
	 * @param array[] $rows SHOW COLUMNS or SHOW INDEX rows
	 * @param string $key row key carrying the name, 'Field' or 'Key_name'
	 * @param string $name name to look for
	 * @return bool
	 */
	private function hasNamed($rows, $key, $name)
	{
		foreach((array) $rows as $row)
		{
			if(isset($row[$key]) && $row[$key] === $name)
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Insert one field-typed row through the query builder, preserving the exact
	 * stored bytes of the deprecated array-form insert() this replaces.
	 *
	 * Mirrors the legacy e_db::insert() behaviour for typed columns: it merges the
	 * table's field-type tokens (so each value is stored byte-identically via
	 * valuesTyped()) and fills any NOT NULL column without a default, exactly as
	 * the legacy path did before binding.
	 *
	 * @param e_db   $db    Database handle (preserves the connection instance).
	 * @param string $table Logical table name (no '#', no prefix).
	 * @param array  $data  column => value row.
	 * @return int|bool execute() result: affected rows on success, false on error
	 *                  (same truthiness as the legacy insert() return).
	 */
	private function insertTypedRow($db, $table, $data)
	{
		$defs = $db->getFieldDefs($table);
		if(!is_array($defs))
		{
			$defs = array();
		}

		if(isset($defs['_NOTNULL']))
		{
			foreach($defs['_NOTNULL'] as $field => $default)
			{
				if(!isset($data[$field]))
				{
					$data[$field] = $default;
				}
			}
		}

		return $db->createQueryBuilder()->insert($table)->valuesTyped($data)->execute();
	}
}
