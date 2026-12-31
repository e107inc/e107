<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A column that somebody made longer keeps the text that only fits there, whichever way the database is repaired.
 */
class databaseRepairKeepsTextTest extends \Codeception\Test\Unit
{
	/** @var string */
	private $address;

	protected function _before()
	{
		$this->address = 'https://example.com/?'.str_repeat('a', 279);

		e107::getMessage()->reset();
		e107::getDb()->gen('RENAME TABLE `'.MPREFIX.'links` TO `'.MPREFIX.'aa_links_before`');
		e107::getDb()->gen('CREATE TABLE `'.MPREFIX.'links` LIKE `'.MPREFIX.'aa_links_before`');
		e107::getDb()->gen('ALTER TABLE `'.MPREFIX."links` CHANGE `link_url` `link_url` varchar(500) NOT NULL DEFAULT ''");
		e107::getDb()->gen('INSERT INTO `'.MPREFIX."links` SET link_name = 'Long address', link_url = '".$this->address."'");
		$this->forgetWhatWasCompared();
		$this->compareNothingButTheLinks();
	}

	protected function _after()
	{
		unset($_POST['runfix'], $_POST['fix']);

		e107::getDb()->gen('DROP TABLE `'.MPREFIX.'links`');
		e107::getDb()->gen('RENAME TABLE `'.MPREFIX.'aa_links_before` TO `'.MPREFIX.'links`');
		$this->forgetWhatWasCompared();
		e107::getMessage()->reset();
	}

	private function forgetWhatWasCompared()
	{
		/** @var db_verify $check */
		$check = e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php');
		$check->errors = $check->fixList = $check->results = array();
		$check->__construct();
	}

	/**
	 * The other tests share this database and need the rest of it as it is.
	 */
	private function compareNothingButTheLinks()
	{
		$check = e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php');
		$other = array_diff($check->sqlFileTables['core']['tables'], array('links'));
		$check->sqlFileTables = array('core' => $check->sqlFileTables['core']);

		foreach(array('tables', 'data', 'engine', 'charset') as $part)
		{
			if(isset($check->sqlFileTables['core'][$part]))
			{
				$check->sqlFileTables['core'][$part] = array_diff_key($check->sqlFileTables['core'][$part], $other);
			}
		}
	}

	public function testTheUpdateOfTheCoreStructure()
	{
		require_once(e_ADMIN.'update_routines.php');

		update_core_database('do');

		$this->assertAddressIsWhole(e107::getMessage()->render());
	}

	public function testATickedRowUnderCheckDatabaseValidity()
	{
		if(!defined('SEP'))
		{
			define('SEP', ' &raquo; ');
		}

		$_POST['runfix'] = 1;
		$_POST['fix'] = array('core' => array('links' => array('link_url' => array('alter'))));

		ob_start();
		e107::getSingleton('db_verify', e_HANDLER.'db_verify_class.php')->verify();
		$page = ob_get_clean();

		$this->assertAddressIsWhole($page);
	}

	/**
	 * @param string $shown what the page tells the owner
	 */
	private function assertAddressIsWhole($shown)
	{
		self::assertSame($this->address, e107::getDb()->retrieve('links', 'link_url', "link_name = 'Long address'"));
		self::assertStringContainsString('The column `link_url` of the table `'.MPREFIX.'links` was left as it is', $shown);
	}
}
