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
 * Which existing accounts a user import may write over.
 */
class userImportReplaceTest extends \Test\Unit
{
	const PREFIX = 'importprobe';

	/** @var user_import */
	private $import;

	/** @var array<string, string|null> user 1 as the test found it */
	private $mainAdmin;

	/** @var int the lowest user id no account holds */
	private $freeId;

	protected function _before()
	{
		require_once(e_PLUGIN.'import/import_user_class.php');

		$this->mainAdmin = e107::getDb()->createQueryBuilder()->select('*')->from('user')->where('user_id', 1)->fetchRow();
		$this->freeId = (int) e107::getDb()->createQueryBuilder()->from('user')->max('user_id') + 1;
		$this->import = new user_import();
	}

	protected function _after()
	{
		$sql = e107::getDb();
		$sql->createQueryBuilder()->delete('user')->whereLike('user_loginname', self::PREFIX.'%')->execute();
		$sql->createQueryBuilder()->delete('user')->whereLike('user_name', self::PREFIX.'%')->execute();
		$sql->createQueryBuilder()->replace('user')->values($this->mainAdmin)->execute();
	}

	/**
	 * @param array<string, int|string> $fields
	 * @return int|true what {@see user_import::saveData()} answered
	 */
	private function import(array $fields)
	{
		return $this->import->saveData(array_merge($this->import->getDefaults(), array('user_password' => md5('x')), $fields));
	}

	/**
	 * @param array<string, int|string> $fields
	 */
	private function existing(array $fields)
	{
		self::assertNotFalse(e107::getDb()->createQueryBuilder()->insert('user')->values(array_merge(array(
			'user_password'  => md5('x'),
			'user_email'     => '',
			'user_signature' => '',
			'user_prefs'     => '',
			'user_class'     => '',
			'user_perms'     => '',
			'user_realm'     => '',
			'user_join'      => 1262304000,
		), $fields))->execute());
	}

	/**
	 * @param int    $id
	 * @param string $column
	 * @return string|null null when there is no such account
	 */
	private function column($id, $column)
	{
		return e107::getDb()->createQueryBuilder()->select($column)->from('user')->where('user_id', $id)->fetchOne();
	}

	public function testANameTheMainAdminHoldsLeavesTheMainAdminInPlace()
	{
		$result = $this->import(array(
			'user_name'      => strtoupper($this->mainAdmin['user_name']),
			'user_loginname' => self::PREFIX.'a',
		));

		$this->assertSame($this->mainAdmin['user_loginname'], $this->column(1, 'user_loginname'));
		$this->assertSame(4, $result);
	}

	public function testANameLongerThanTheColumnLeavesTheMainAdminInPlace()
	{
		$result = $this->import(array(
			'user_name'      => str_pad($this->mainAdmin['user_name'], 100).'x',
			'user_loginname' => self::PREFIX.'pad',
		));

		$this->assertSame($this->mainAdmin['user_loginname'], $this->column(1, 'user_loginname'));
		$this->assertSame(4, $result);
	}

	public function testALoginNameAnotherMemberHoldsLeavesThatMemberInPlace()
	{
		$this->existing(array('user_id' => $this->freeId, 'user_name' => self::PREFIX.'40', 'user_loginname' => self::PREFIX.'member'));

		$result = $this->import(array(
			'user_id'        => $this->freeId + 1,
			'user_name'      => self::PREFIX.'41',
			'user_loginname' => strtoupper(self::PREFIX.'member'),
		));

		$this->assertSame(self::PREFIX.'40', $this->column($this->freeId, 'user_name'));
		$this->assertNull($this->column($this->freeId + 1, 'user_name'));
		$this->assertSame(4, $result);
	}

	public function testTheIdOfAMainAdminLeavesThatMainAdminInPlace()
	{
		$this->existing(array(
			'user_id'        => $this->freeId + 2,
			'user_name'      => self::PREFIX.'owner',
			'user_loginname' => self::PREFIX.'owner',
			'user_admin'     => 1,
			'user_perms'     => '0',
		));

		$result = $this->import(array('user_id' => $this->freeId + 2, 'user_name' => self::PREFIX.'42', 'user_loginname' => self::PREFIX.'42'));

		$this->assertSame(self::PREFIX.'owner', $this->column($this->freeId + 2, 'user_name'));
		$this->assertSame(4, $result);
	}

	public function testTheIdOfAnotherMemberLeavesThatMemberInPlace()
	{
		$this->existing(array('user_id' => $this->freeId + 3, 'user_name' => self::PREFIX.'carol', 'user_loginname' => self::PREFIX.'carol'));

		$result = $this->import(array('user_id' => $this->freeId + 3, 'user_name' => self::PREFIX.'dave', 'user_loginname' => self::PREFIX.'dave'));

		$this->assertSame(self::PREFIX.'carol', $this->column($this->freeId + 3, 'user_loginname'));
		$this->assertSame(4, $result);
	}

	public function testAMemberImportedAgainLeavesTheAccountTheFirstImportWrote()
	{
		$record = array('user_id' => $this->freeId + 4, 'user_name' => self::PREFIX.'44', 'user_loginname' => self::PREFIX.'44', 'user_email' => 'first@example.test');

		$this->assertTrue($this->import($record));

		$result = $this->import(array_merge($record, array('user_email' => 'again@example.test')));

		$this->assertSame('first@example.test', $this->column($this->freeId + 4, 'user_email'));
		$this->assertSame(4, $result);
	}

	public function testANewMemberIsAdded()
	{
		$result = $this->import(array('user_name' => self::PREFIX.'new', 'user_loginname' => self::PREFIX.'new'));

		$this->assertTrue($result);
		$this->assertSame(
			self::PREFIX.'new',
			e107::getDb()->createQueryBuilder()->select('user_name')->from('user')->where('user_loginname', self::PREFIX.'new')->fetchOne()
		);
	}
}
