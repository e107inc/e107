<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * The 2.x update's step that takes No One, Admin and Main Admin out of the class lists accounts stored before they were refused.
 */
class update_routinesClassesNoAccountHoldsTest extends \Test\Unit
{
	const PREFIX = 'p7heldnone';

	/** Stored class list => what the update leaves. */
	const ACCOUNTS = array(
		'3,255'     => '3',
		'255'       => '',
		'254,3,250' => '3',
		'3,248,247' => '3,248,247',
	);

	protected function _before()
	{
		require_once(e_ADMIN.'update_routines.php');
		$this->forget();
	}

	protected function _after()
	{
		$this->forget();
	}

	public function testTheUpdateTakesOutOnlyTheClassesNoAccountMayHoldAndThenHasNothingLeftToDo()
	{
		update_20x_to_latest('do');
		$this->assertTrue(update_20x_to_latest('check'), 'The fixture must have nothing else pending, or the check below proves nothing.');

		$this->haveAccounts();
		$this->assertFalse(update_20x_to_latest('check'), 'update_needed() reports by returning false');

		update_20x_to_latest('do');

		$this->assertSame(array_values(self::ACCOUNTS), $this->storedClasses());
		$this->assertTrue(update_20x_to_latest('check'), 'Nothing is left pending once the update has run.');

		update_20x_to_latest('do');

		$this->assertSame(array_values(self::ACCOUNTS), $this->storedClasses(), 'A second run changes nothing.');
	}

	private function haveAccounts()
	{
		$n = 0;

		foreach(array_keys(self::ACCOUNTS) as $classes)
		{
			$name = self::PREFIX.$n++;
			e107::getDb()->createQueryBuilder()->insert('user')->values(array(
				'user_name'      => $name,
				'user_loginname' => $name,
				'user_email'     => $name.'@e107help.test',
				'user_password'  => '',
				'user_join'      => time(),
				'user_ban'       => 0,
				'user_class'     => $classes,
			))->execute();
		}
	}

	/**
	 * @return array each fixture account's stored class list, in the order {@see update_routinesClassesNoAccountHoldsTest::ACCOUNTS} lists them
	 */
	private function storedClasses()
	{
		return array_map('strval', e107::getDb()->createQueryBuilder()->select('user_class')->from('user')
			->whereLike('user_loginname', self::PREFIX.'%')->orderBy('user_id')->fetchColumn());
	}

	private function forget()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->whereLike('user_loginname', self::PREFIX.'%')->execute();
	}
}
