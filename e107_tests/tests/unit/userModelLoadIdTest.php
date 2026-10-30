<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A user model loads the user its id names as an integer, which is how the user list's row triggers check that id first, so a check and the load that follows it read the same account.
 */
class userModelLoadIdTest extends \Test\Unit
{
	const NAME = 'loadidprobe';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::NAME,
			'user_loginname' => self::NAME,
			'user_email'     => self::NAME . '@example.com',
			'user_password'  => '',
			'user_ban'       => 0,
			'user_join'      => 1262304000,
			'user_class'     => '',
			'user_perms'     => '',
			'user_prefs'     => '',
			'user_realm'     => '',
			'user_xup'       => '',
		));
		self::assertGreaterThan(0, $this->userId);
	}

	protected function _after()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
		e107::setRegistry('core/e107/user/' . $this->userId, null);
	}

	/**
	 * @dataProvider idForms
	 * @param callable $form the id as a request would carry it, given the account's id
	 */
	public function testTheModelLoadsTheUserTheIdNamesAsAnInteger($form)
	{
		$id = $form($this->userId);

		self::assertSame((int) $id, (int) e107::getSystemUser($id, false)->getId());
	}

	/**
	 * @return array numeric strings that are not plain integers: a fraction, and the exponent form that names the account to MySQL and, before PHP 7.1, 0 to (int)
	 */
	public function idForms()
	{
		return array(
			'a fraction'    => array(function ($uid) { return $uid . '.5'; }),
			'exponent form' => array(function ($uid) { return '0.' . $uid . 'e' . strlen($uid); }),
		);
	}
}
