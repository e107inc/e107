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
	 * What the user plugin's e_user delete() provider writes when members delete their own account.
	 */
	class userDeleteProviderTest extends \Codeception\Test\Unit
	{
		public function testADeletedAccountKeepsNoSignInIdentityAndNoRights()
		{
			require_once(e_PLUGIN.'user/e_user.php');

			$provider = new user_user();
			$config = $provider->delete(123);
			$kept = array_intersect_key($config['user'], array_flip(array('user_xup', 'user_class', 'user_admin', 'user_perms')));

			$this->assertSame(array('user_xup' => '', 'user_class' => '', 'user_admin' => 0, 'user_perms' => ''), $kept);
		}
	}
