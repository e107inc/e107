<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A new account is saved with its extended fields whatever validation settings each field stores, as a plugin's <extendedFields> stores none.
 */
class e_user_extended_modelTest extends \Codeception\Test\Unit
{
	const FIELD = 'p7xf_probe';

	const LOGIN = 'p7xf_member';

	protected function _after()
	{
		e107::getUserExt()->user_extended_remove(self::FIELD, self::FIELD);
		e107::getUserStructure()->loadBatch(true);

		$id = (int) e107::getDb()->retrieve('user', 'user_id', "user_loginname = '".self::LOGIN."'");
		e107::getDb()->delete('user_extended', 'user_extended_id = '.$id);
		e107::getDb()->delete('user', 'user_id = '.$id);
	}

	public function testANewAccountIsSavedBesideAFieldAPluginDeclared()
	{
		self::assertTrue((bool) e107::getUserExt()->user_extended_add_system(self::FIELD, EUF_TEXT, '', 'plugin_p7xf'));
		e107::getUserStructure()->loadBatch(true);

		$user = e107::getSystemUser(0, false);
		$user->setData(array(
			'user_id'          => null,
			'user_name'        => self::LOGIN,
			'user_loginname'   => self::LOGIN,
			'user_login'       => self::LOGIN,
			'user_customtitle' => '',
			'user_email'       => self::LOGIN.'@example.test',
			'user_password'    => e107::getUserSession()->HashPassword('p7xf-'.self::LOGIN, self::LOGIN),
			'user_sess'        => '',
			'user_image'       => '',
			'user_signature'   => '',
			'user_hideemail'   => 1,
			'user_join'        => time(),
			'user_lastvisit'   => 0,
			'user_currentvisit' => 0,
			'user_comments'    => 0,
			'user_ip'          => '',
			'user_ban'         => 0,
			'user_prefs'       => '',
			'user_visits'      => 0,
			'user_admin'       => 0,
			'user_perms'       => '',
			'user_realm'       => '',
			'user_class'       => '',
			'user_pwchange'    => time(),
		));
		$user->getExtendedModel();
		$user->save(true);

		self::assertFalse($user->hasError());
		self::assertGreaterThan(0, (int) e107::getDb()->retrieve('user_extended', 'user_extended_id', 'user_extended_id = '.(int) $user->getId()));
	}
}
