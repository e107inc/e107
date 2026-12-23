<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Which classes an account holds through the class tree, and that Admin and Main Admin come from its administrator rights.
 */
class userClassTreeTest extends \Test\Unit
{
	use \Test\ClassTreeRows;

	protected function _before()
	{
		$this->keepClassTree();
	}

	protected function _after()
	{
		$this->restoreClassTree();
	}

	public function testTheDefaultTreeLeavesAdminToAdministrators()
	{
		$this->haveDefaultTree();
		$this->haveAdministrators();
		$this->haveUser('member', '');
		$this->haveUser('admins and mods', (string) e_UC_ADMINMOD);

		$this->assertOnlyAdministratorsAreAdmin();
		self::assertSame($this->idsOf(array('admins and mods', 'admin in admins and mods', 'main admin in admins and mods')),
			$this->holdersAmongPlanted(e_UC_ADMINMOD));
	}

	public function testAClassUnderAdminOrMainAdminHoldsNeither()
	{
		$underAdmin = $this->haveClass('e107help under admin', e_UC_ADMIN);
		$underMainAdmin = $this->haveClass('e107help under main admin', e_UC_MAINADMIN);
		$this->haveAdministrators();
		$this->haveUser('under admin', (string) $underAdmin);
		$this->haveUser('under main admin', (string) $underMainAdmin);
		$this->haveUser('admin under main admin', (string) $underMainAdmin, 1, '4.');

		$this->assertOnlyAdministratorsAreAdmin(array('admin under main admin'));
		self::assertSame($this->idsOf(array('under admin')), $this->holdersAmongPlanted($underAdmin));
		self::assertSame($this->idsOf(array('under main admin', 'admin under main admin')), $this->holdersAmongPlanted($underMainAdmin));
	}

	public function testNewUsersUnderAdminDoNotHoldIt()
	{
		$this->haveParent(e_UC_NEWUSER, e_UC_ADMIN);
		$this->haveAdministrators();
		$this->haveUser('new user', (string) e_UC_NEWUSER, 0, '', time());

		$this->assertOnlyAdministratorsAreAdmin();
		self::assertContains($this->users['new user'], $this->holdersAmongPlanted(e_UC_NEWUSER));
	}

	public function testAClassAboveAdminPassesOnWhatStandsBelowAdmin()
	{
		$above = $this->haveClass('e107help above admin', e_UC_NOBODY);
		$this->haveParent(e_UC_ADMIN, $above);
		$below = $this->haveClass('e107help below admin', e_UC_ADMIN);
		$this->haveAdministrators();
		$this->haveUser('above', (string) $above);
		$this->haveUser('below', (string) $below);

		$this->assertOnlyAdministratorsAreAdmin();
		self::assertSame($this->idsOf(array('above', 'below')), $this->holdersAmongPlanted($below));
		self::assertSame($this->idsOf(array('above')), $this->holdersAmongPlanted($above));
	}

	public function testOtherClassesComeThroughBothTrees()
	{
		$outer = $this->haveClass('e107help outer', e_UC_PUBLIC);
		$inner = $this->haveClass('e107help inner', $outer);
		$upper = $this->haveClass('e107help upper', e_UC_NOBODY);
		$lower = $this->haveClass('e107help lower', $upper);
		$this->haveUser('inner', (string) $inner);
		$this->haveUser('upper', (string) $upper);
		$this->haveUser('lower', (string) $lower);

		self::assertSame($this->idsOf(array('inner')), $this->holdersAmongPlanted($outer));
		self::assertSame($this->idsOf(array('upper', 'lower')), $this->holdersAmongPlanted($lower));
		self::assertSame($this->idsOf(array('upper')), $this->holdersAmongPlanted($upper));
	}

	public function testOnlyTheClassesAskedForBringAdminMainAdminAndNoOne()
	{
		$userClass = e107::getUserClass();
		$userClass->class_tree = array(
			7 => array('userclass_accum' => '0,255, 254,250,7,8'),
			8 => array('userclass_accum' => ''),
		);

		self::assertSame('7,0,8', $userClass->get_all_user_classes('7'));
		self::assertSame('254,250,255', $userClass->get_all_user_classes('254,250,255'));
		self::assertSame(array('9', '7', '0', '8', '254'), array_values($userClass->get_all_user_classes('9,7,254', true)));
	}

	public function testTheShortestListOfClassesKeepsAdmin()
	{
		$this->haveDefaultTree();
		$outer = $this->haveClass('e107help outer', e_UC_PUBLIC);
		$inner = $this->haveClass('e107help inner', $outer);
		$userClass = e107::getUserClass();

		self::assertSame(e_UC_ADMINMOD.','.e_UC_ADMIN, $userClass->normalise_classes(e_UC_ADMINMOD.','.e_UC_ADMIN));
		self::assertSame((string) $inner, $userClass->normalise_classes($outer.','.$inner));
	}

	public function testTheUsersOfAClassAndItsHierarchyStillIncludeAdministrators()
	{
		$this->haveDefaultTree();
		$this->haveAdministrators();
		$this->haveUser('member', '');
		$this->haveUser('admins and mods', (string) e_UC_ADMINMOD);

		$found = array_intersect($this->users, array_keys(e107::getUserClass()->getUsersInClass(e_UC_ADMINMOD, 'user_name', true)));

		self::assertSame(array('admin', 'main admin', 'admin in admins and mods', 'main admin in admins and mods', 'admins and mods'),
			array_keys($found));
	}

	/**
	 * @return void
	 */
	private function haveAdministrators()
	{
		$this->haveUser('admin', '', 1, '1.2.3');
		$this->haveUser('main admin', '', 1, '0');
		$this->haveUser('admin in admins and mods', (string) e_UC_ADMINMOD, 1, '1.2.3');
		$this->haveUser('main admin in admins and mods', (string) e_UC_ADMINMOD, 1, '0');
	}

	/**
	 * @param string[] $others further planted administrators without main administrator rights
	 * @return void
	 */
	private function assertOnlyAdministratorsAreAdmin(array $others = array())
	{
		$main = array('main admin', 'main admin in admins and mods');

		self::assertSame($this->idsOf(array_merge($main, array('admin', 'admin in admins and mods'), $others)),
			$this->holdersAmongPlanted(e_UC_ADMIN), 'who holds Admin');
		self::assertSame($this->idsOf($main), $this->holdersAmongPlanted(e_UC_MAINADMIN), 'who holds Main Admin');
	}

	/**
	 * @param int $classId
	 * @param int $parent
	 * @return void
	 */
	private function haveParent($classId, $parent)
	{
		e107::getDb()->createQueryBuilder()->update('userclass_classes')
			->set('userclass_parent', (int) $parent)
			->where('userclass_id', (int) $classId)->execute();

		$this->rebuildTree(new user_class_admin());
	}
}
