<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * {@see user_import::saveData()}: the extended row of an imported user without a user_id of its own, and how the member's text is stored.
 */
class import_userTest extends \Codeception\Test\Unit
{
	const FIELD = 'user_importprobe';

	/** @var string[] */
	private $names = array('importprobe_one', 'importprobe_two');

	/** @var array the main admin's extended row before the test, empty when there is none */
	private $adminExtended;

	/** @var mixed $_E107['phpunit'] before the test: without it check_class() grants a CLI caller everything */
	private $phpunit;

	protected function _before()
	{
		$this->phpunit = isset($GLOBALS['_E107']['phpunit']) ? $GLOBALS['_E107']['phpunit'] : null;
		$GLOBALS['_E107']['phpunit'] = true;

		require_once(e_PLUGIN.'import/import_user_class.php');

		e107::getDb()->gen('ALTER TABLE `'.MPREFIX.'user_extended` ADD `'.self::FIELD.'` VARCHAR(255) NULL');

		$this->adminExtended = $this->extendedRow(1);
	}

	protected function _after()
	{
		$GLOBALS['_E107']['phpunit'] = $this->phpunit;

		$sql = e107::getDb();

		$ids = array_filter(array_map(array($this, 'userId'), $this->names));

		if (!empty($ids))
		{
			$sql->delete('user_extended', 'user_extended_id IN ('.implode(',', $ids).')');
			$sql->delete('user', 'user_id IN ('.implode(',', $ids).')');
		}

		if ($this->adminExtended && $this->extendedRow(1) !== $this->adminExtended)
		{
			$sql->replace('user_extended', $this->adminExtended);
		}

		$sql->gen('ALTER TABLE `'.MPREFIX.'user_extended` DROP `'.self::FIELD.'`');
	}

	/**
	 * @param string $name
	 * @return int the id of the user with that name; 0 when there is none
	 */
	private function userId($name)
	{
		return (int) e107::getDb()->retrieve('user', 'user_id', "user_name = '".$name."'");
	}

	/**
	 * @param int $id
	 * @return array empty when there is no such row
	 */
	private function extendedRow($id)
	{
		return e107::getDb()->retrieve('user_extended', '*', 'user_extended_id = '.(int) $id);
	}

	public function testEachImportedUserGetsAnExtendedRowOfItsOwn()
	{
		$import = new user_import();
		$import->actualExtended[] = self::FIELD;

		foreach ($this->names as $name)
		{
			$user = $import->getDefaults();
			$user['user_name'] = $name;
			$user['user_loginname'] = $name;
			$user['user_password'] = 'not-a-hash';
			$user[self::FIELD] = $name;

			self::assertTrue($import->saveData($user), $name.' must be saved');
		}

		foreach ($this->names as $name)
		{
			$row = $this->extendedRow($this->userId($name));

			self::assertNotEmpty($row, $name.' must have an extended row');
			self::assertSame($name, $row[self::FIELD]);
		}

		self::assertSame($this->adminExtended, $this->extendedRow(1), "The main admin's extended row must be left as it was");
	}

	/**
	 * @dataProvider memberText
	 * @param string $source
	 * @param string $stored
	 */
	public function testTheMembersTextIsStoredEncoded($source, $stored)
	{
		$import = new user_import();
		$import->actualExtended[] = self::FIELD;

		$user = $import->getDefaults();
		$user['user_name'] = $this->names[0];
		$user['user_loginname'] = $this->names[0];
		$user['user_password'] = '$H$9"<\'&hash';
		$user['user_prefs'] = 'a:1:{s:4:"note";s:3:"<i>";}';
		$user['user_signature'] = $source;
		$user['user_email'] = $source;
		$user[self::FIELD] = $source;

		self::assertTrue($import->saveData($user));

		$row = e107::getDb()->retrieve('user', '*', "user_name = '".$this->names[0]."'");
		$extended = $this->extendedRow($row['user_id']);

		self::assertSame($stored, $row['user_signature']);
		self::assertSame($stored, $row['user_email']);
		self::assertSame($stored, $extended[self::FIELD]);
		self::assertSame($user['user_password'], $row['user_password']);
		self::assertSame($user['user_prefs'], $row['user_prefs']);
	}

	public function testADisplayNameIsStoredEncodedAndALoginNameAsGiven()
	{
		$loginName = "importprobe_o'neill";
		$this->names[] = "importprobe_o&#039;neill";

		$import = new user_import();
		$user = $import->getDefaults();
		$user['user_name'] = $loginName;
		$user['user_loginname'] = $loginName;
		$user['user_password'] = 'not-a-hash';

		self::assertTrue($import->saveData($user));

		$row = e107::getDb()->retrieve('user', '*', "user_name = 'importprobe_o&#039;neill'");

		self::assertNotEmpty($row, 'the display name must be stored encoded');
		self::assertSame($loginName, $row['user_loginname']);
	}

	/**
	 * @return array
	 */
	public function memberText()
	{
		return array(
			'plain text'            => array('Regards, Jo [b]Smith[/b]', 'Regards, Jo [b]Smith[/b]'),
			'an element'            => array('<svg onload=x></svg><i>Regards</i>', 'Regards'),
			'a quote'               => array("o'neill\"x@example.com", 'o&#039;neill&quot;x@example.com'),
			'a php block'           => array('[php]x[/php]', '&#91;php]x[/php]'),
			'a line break'          => array('Jo<br />Smith', "Jo\nSmith"),
			'encoded in a code block' => array('[code]&lt;i&gt;[/code]', '[code]&lt;i&gt;[/code]'),
			'an ampersand'          => array('Jo & Co', 'Jo &amp; Co'),
			'text encoded already'  => array('Jo &amp; &quot;Co&quot; &lt;i&gt; it&#039;s', 'Jo &amp; &quot;Co&quot; &lt;i&gt; it&#039;s'),
		);
	}

	/** @return array[] what the source says about the address, and what is stored */
	public function addressSettings()
	{
		return array('nothing' => array(null, 1), 'an empty text' => array('', 1), 'shown' => array(0, 0), 'hidden' => array('1', 1));
	}

	/**
	 * @dataProvider addressSettings
	 * @param mixed $source
	 * @param int $stored
	 */
	public function testAnAddressIsHiddenUnlessTheSourceShowsIt($source, $stored)
	{
		$import = new user_import();
		$user = array_merge($import->getDefaults(), array(
			'user_name'      => $this->names[0],
			'user_loginname' => $this->names[0],
			'user_password'  => 'not-a-hash',
			'user_hideemail' => $source,
		));

		self::assertTrue($import->saveData($user));
		self::assertSame($stored, (int) e107::getDb()->retrieve('user', 'user_hideemail', "user_name = '".$this->names[0]."'"));
	}
}
