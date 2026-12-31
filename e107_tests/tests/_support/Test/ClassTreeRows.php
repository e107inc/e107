<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107;
use user_class;
use user_class_admin;

/**
 * User classes set in a tree, and accounts that hold them, for one test; keep this in PHP 5.6 syntax.
 */
trait ClassTreeRows
{
	/** @var array[] every userclass_classes row as it was before the test */
	private $classRows = array();

	/** @var user_class the shared class tree, put back after the test */
	private $savedUserClass;

	/** @var int[] user ids planted, keyed by role */
	private $users = array();

	/**
	 * Remembers the user classes and gives the test a class tree of its own; {@see ClassTreeRows::restoreClassTree()} ends it.
	 *
	 * @return void
	 */
	protected function keepClassTree()
	{
		$this->classRows = e107::getDb()->createQueryBuilder()
			->select('*')->from('userclass_classes')->fetchAll();

		$this->savedUserClass = e107::getUserClass();
		e107::setRegistry('core/e107/singleton/user_class', new user_class());
	}

	/**
	 * Takes the planted accounts away and puts the user classes back.
	 *
	 * @return void
	 */
	protected function restoreClassTree()
	{
		$failed = PlantedRows::delete(e107::getDb(), 'user', 'user_id', $this->users);
		$this->users = array();

		$classesFailed = '';

		if($this->classRows)
		{
			$db = e107::getDb();
			$qb = $db->createQueryBuilder();
			$classesFailed = PlantedRows::joined(array(
				PlantedRows::refusal($db, $qb->delete('userclass_classes')->where($qb->expr()->gte('userclass_id', 0))->execute()),
				PlantedRows::refusal($db, $db->createQueryBuilder()->insert('userclass_classes')->values($this->classRows)->execute()),
			));
		}

		e107::getCache()->clear_sys(UC_CACHE_TAG);

		if($this->savedUserClass)
		{
			e107::setRegistry('core/e107/singleton/user_class', $this->savedUserClass);
		}

		self::assertSame('', $failed, 'The case left users behind');
		self::assertSame('', $classesFailed, 'The case could not put the user classes back');
	}

	/**
	 * Creates a class the way the class form does, tree included.
	 *
	 * @param string $name
	 * @param int $parent
	 * @return int the new class id
	 */
	protected function haveClass($name, $parent)
	{
		$admin = new user_class_admin();
		$id = (int) $admin->findNewClassID();

		self::assertTrue($admin->add_new_class(array(
			'userclass_id'          => $id,
			'userclass_name'        => $name,
			'userclass_description' => $name,
			'userclass_type'        => UC_TYPE_STD,
			'userclass_editclass'   => e_UC_MAINADMIN,
			'userclass_visibility'  => e_UC_MAINADMIN,
			'userclass_parent'      => (int) $parent,
		)), 'the fixture could not create class '.$name);

		$this->rebuildTree($admin);

		return $id;
	}

	/**
	 * The class options' default user hierarchy.
	 *
	 * @return void
	 */
	protected function haveDefaultTree()
	{
		e107::coreLan('userclass2', true);

		$admin = new user_class_admin();
		$admin->set_default_structure();
		$this->rebuildTree($admin);
	}

	/**
	 * @param user_class_admin $admin
	 * @return void
	 */
	protected function rebuildTree($admin)
	{
		e107::getUserClass()->clearCache();
		$admin->calc_tree();
		$admin->save_tree();
		e107::getUserClass()->clearCache();
		e107::getUserClass()->readTree(true);
	}

	/**
	 * @param string $role
	 * @param string $classes user_class as stored
	 * @param int $admin
	 * @param string $perms
	 * @param int $joined
	 * @return void
	 */
	protected function haveUser($role, $classes, $admin = 0, $perms = '', $joined = 1262304000)
	{
		$name = 'e107help class tree '.$role.' '.mt_rand(100000, 999999);

		$id = e107::getDb()->createQueryBuilder()->insert('user')->insertGetId(array(
			'user_name'      => $name,
			'user_loginname' => $name,
			'user_email'     => str_replace(' ', '.', $name).'@example.com',
			'user_password'  => md5($name),
			'user_join'      => (int) $joined,
			'user_ban'       => 0,
			'user_class'     => $classes,
			'user_admin'     => (int) $admin,
			'user_perms'     => $perms,
		));

		self::assertNotEmpty($id, 'the fixture could not plant user '.$role);

		$this->users[$role] = (int) $id;
	}

	/**
	 * @param int $classId
	 * @return int[] sorted
	 */
	protected function holdersAmongPlanted($classId)
	{
		$holders = array();

		foreach($this->users as $id)
		{
			$user = e107::getObject('e_system_user');
			$user->load($id);

			if(in_array((int) $classId, array_map('intval', $user->getClassList()), true))
			{
				$holders[] = $id;
			}
		}

		sort($holders);

		return $holders;
	}

	/**
	 * @param string[] $roles
	 * @return int[] sorted
	 */
	protected function idsOf(array $roles)
	{
		$ids = array();

		foreach($roles as $role)
		{
			$ids[] = $this->users[$role];
		}

		sort($ids);

		return $ids;
	}
}
