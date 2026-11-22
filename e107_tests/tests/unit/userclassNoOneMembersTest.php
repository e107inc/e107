<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * No One, Admin and Main Admin are never written into an account's classes by the class API or by any route that hands out the initial classes, which still add a real class, and are never among the classes an account may join itself.
 */
class userclassNoOneMembersTest extends \Test\Unit
{
	const MEMBER = 'p7noonemember';

	/** A class every stock site has. */
	const REAL_CLASS = 3;

	/** The initial classes a site set before No One, Admin and Main Admin were refused. */
	const INITIAL_CLASSES = '3,250,254,255';

	/** The social login account {@see userclassNoOneMembersTestAdapter} signs in as. */
	const SOCIAL_ID = 'p7noonexup';

	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->dropMember();

		$this->userId = (int) e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => self::MEMBER,
			'user_loginname' => self::MEMBER,
			'user_email'     => self::MEMBER.'@e107help.test',
			'user_password'  => '',
			'user_join'      => time(),
			'user_ban'       => 0,
			'user_class'     => '2',
		));
		self::assertNotEmpty($this->userId);
	}

	protected function _after()
	{
		$this->dropMember();
	}

	public function testAddClassDoesNotGiveAnAccountNoOne()
	{
		e107::getSystemUser($this->userId, false)->addClass(e_UC_NOBODY);

		self::assertSame('2', $this->storedClasses());
	}

	public function testAddClassDoesNotGiveAnAccountAdminOrMainAdmin()
	{
		e107::getSystemUser($this->userId, false)->addClass(e_UC_ADMIN);
		e107::getSystemUser($this->userId, false)->addClass(e_UC_MAINADMIN);

		self::assertSame('2', $this->storedClasses());
	}

	public function testAddClassStillGivesAnAccountARealClass()
	{
		e107::getSystemUser($this->userId, false)->addClass(self::REAL_CLASS);

		self::assertSame('2,'.self::REAL_CLASS, $this->storedClasses());
	}

	public function testClassAddDoesNotGiveAnAccountNoOne()
	{
		e107::getSingleton('user_class_admin')->class_add(e_UC_NOBODY, array($this->userId => '2'));

		self::assertSame('2', $this->storedClasses());
	}

	public function testClassAddStillGivesAnAccountARealClass()
	{
		e107::getSingleton('user_class_admin')->class_add(self::REAL_CLASS, array($this->userId => '2'));

		self::assertSame('2,'.self::REAL_CLASS, $this->storedClasses());
	}

	public function testAClassEveryoneManagesIsOfferedToJoinOnlyIfItTakesMembers()
	{
		$userClass = e107::getUserClass();
		$tree = $userClass->class_tree;
		$managed = array(e_UC_MAINADMIN, e_UC_ADMIN, e_UC_NOBODY, self::REAL_CLASS);

		try
		{
			foreach($managed as $id)
			{
				$userClass->class_tree[$id]['userclass_editclass'] = e_UC_PUBLIC;
			}

			$offered = array_map('intval', $userClass->get_editable_classes(e_UC_PUBLIC, true));
		}
		finally
		{
			$userClass->class_tree = $tree;
		}

		self::assertSame(array(self::REAL_CLASS), array_values(array_intersect($managed, $offered)));
	}

	public function testVerificationGivesAnAccountOnlyTheInitialClassesItMayHold()
	{
		$restore = $this->withCorePrefs(array('initial_user_classes' => self::INITIAL_CLASSES, 'user_new_period' => 0));

		try
		{
			$classes = explode(',', (string) e107::getUserSession()->userClassUpdate(array('user_class' => '2'), 'userall'));
		}
		finally
		{
			$restore();
		}

		sort($classes);
		self::assertSame(array('2', (string) self::REAL_CLASS), $classes);
	}

	public function testASocialLoginsFirstSignInGivesTheAccountOnlyTheInitialClassesItMayHold()
	{
		$restore = $this->withCorePrefs(array('initial_user_classes' => self::INITIAL_CLASSES, 'social_login_active' => 1));
		$this->dropSocialAccount();

		try
		{
			$provider = new e_user_provider('Facebook', array(
				'callback'  => SITEURL,
				'providers' => array('Facebook' => array('enabled' => true, 'adapter' => 'userclassNoOneMembersTestAdapter')),
			));

			self::assertTrue($provider->login(false, false, false));

			$classes = (string) e107::getDb()->createQueryBuilder()->select('user_class')->from('user')
				->where('user_xup', 'Facebook_'.self::SOCIAL_ID)->fetchOne();
		}
		finally
		{
			e107::getUser()->setProvider(null);
			$this->dropSocialAccount();
			$restore();
		}

		self::assertSame((string) self::REAL_CLASS, $classes);
	}

	/**
	 * @return string
	 */
	private function storedClasses()
	{
		return (string) e107::getDb()->createQueryBuilder()->select('user_class')->from('user')
			->where('user_id', $this->userId)->fetchOne();
	}

	private function dropMember()
	{
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_loginname', self::MEMBER)->execute();
	}

	private function dropSocialAccount()
	{
		$ids = e107::getDb()->createQueryBuilder()->select('user_id')->from('user')
			->where('user_xup', 'Facebook_'.self::SOCIAL_ID)->fetchColumn();

		if($ids)
		{
			e107::getDb()->createQueryBuilder()->delete('user_extended')->whereIn('user_extended_id', $ids)->execute();
			e107::getDb()->createQueryBuilder()->delete('user')->whereIn('user_id', $ids)->execute();
		}
	}
}

/**
 * The provider's side of a first sign-in, accepted at once: an account e107 has never seen.
 */
class userclassNoOneMembersTestAdapter
{
	public function isConnected()
	{
		return false;
	}

	public function authenticate()
	{
	}

	/**
	 * @return \Hybridauth\User\Profile
	 */
	public function getUserProfile()
	{
		$profile = new \Hybridauth\User\Profile();
		$profile->identifier = userclassNoOneMembersTest::SOCIAL_ID;
		$profile->displayName = userclassNoOneMembersTest::SOCIAL_ID;
		$profile->email = userclassNoOneMembersTest::SOCIAL_ID.'@e107help.test';

		return $profile;
	}
}
