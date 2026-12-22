<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Saving usersettings.php keeps the "Hide from users" choice on a field the form did not send.
 */
class usersettingsHideFlagsTest extends \Test\Unit
{
	const NAME = 'uehideflags';

	const HIDDEN = 'uehideflagskept';

	const SENT = 'uehideflagssent';

	/** A field's options as the field editor stores them, with "Allow user to hide" on. */
	const PARMS = '^,^^,^^,^1^,^^,^';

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

		foreach(array(self::HIDDEN, self::SENT) as $field)
		{
			e107::getUserExt()->user_extended_add($field, 'Probe', EUF_TEXT, self::PARMS, '', '', 0, e_UC_PUBLIC, e_UC_PUBLIC, e_UC_MEMBER);
		}

		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array(
			'user_extended_id'       => $this->userId,
			'user_hidden_fields'     => '^user_' . self::HIDDEN . '^',
			'user_' . self::HIDDEN   => 'Flat 4, 12 Example Road',
		))->execute();
	}

	protected function _after()
	{
		foreach(array(self::HIDDEN, self::SENT) as $field)
		{
			$id = e107::getDb()->createQueryBuilder()->select('user_extended_struct_id')->from('user_extended_struct')
				->where('user_extended_struct_name', $field)->fetchOne();
			if($id)
			{
				e107::getUserExt()->user_extended_remove($id, $field);
			}
		}

		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $this->userId)->execute();
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
	}

	public function testAFieldTheFormLeftOutStaysHidden()
	{
		$page = $this->saveTheOtherField();

		$stored = e107::getDb()->createQueryBuilder()->select('*')->from('user_extended')->where('user_extended_id', $this->userId)->fetchRow();

		self::assertSame('sent', $stored['user_' . self::SENT], $page);
		self::assertSame('^user_' . self::HIDDEN . '^', $stored['user_hidden_fields']);
	}

	/**
	 * @return string the page after the member saves a form that shows only {@see usersettingsHideFlagsTest::SENT}
	 */
	private function saveTheOtherField()
	{
		$seed = "e107::getUser()->setData(e107::user(" . $this->userId . ")); ";
		$seed .= "\$_POST = array('updatesettings' => 'Update Settings', 'password1' => '', 'password2' => '', ";
		$seed .= "'email' => '" . self::NAME . "@example.com', 'hideemail' => 1, 'ue' => array('user_" . self::SENT . "' => 'sent')); ";

		return $this->renderInBootedCli('usersettings.php', $seed, '', array(
			'USER' => true, 'USERID' => $this->userId, 'ADMIN' => false, 'ADMINPERMS' => '', 'GUEST' => false, 'USERCLASS_LIST' => '253,251,0',
		));
	}
}
