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

/**
 * Extended fields a unit test adds, and what a visitor, another member, the member they belong to and an administrator see of them.
 */
trait ExtendedFieldViewers
{
	/** @var string the options of a field its member may hide, as the field editor stores them: include text, pattern, pattern message, hide, placeholder, help tip */
	protected static $mayHide = '^,^^,^^,^1^,^^,^';

	/** @var string[] the name of every field and category added */
	private $extendedNames = array();

	/**
	 * @param string $name the field's name, without user_
	 * @param string $type the field's type, as {@see \e107_user_extended::user_extended_add()} names it
	 * @param int $read the class that may read it
	 * @param string $parms its options, as user_extended_struct_parms stores them
	 * @return void
	 */
	protected function haveExtendedField($name, $type, $read, $parms = '')
	{
		$ue = e107::getUserExt();
		$ue->user_extended_add($name, 'Probe', $type, $parms, '', '', 0, $read, e_UC_MEMBER, e_UC_MEMBER);
		$this->extendedNames[] = $name;
		self::assertNotEmpty($ue->user_extended_field_exist($name), 'The field was not added, so nothing below can be trusted.');
	}

	/**
	 * @param int $ownerId the member the value belongs to
	 * @param string $name the field's name, without user_
	 * @param string $value
	 * @param string $hidden the member's user_hidden_fields
	 * @return void
	 */
	protected function haveExtendedValue($ownerId, $name, $value, $hidden = '')
	{
		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array(
			'user_extended_id'   => $ownerId,
			'user_hidden_fields' => $hidden,
			'user_' . $name      => $value,
		))->execute();
	}

	/**
	 * @param string $name the category's name, which may be a field's
	 * @return void
	 */
	protected function haveExtendedCategory($name)
	{
		$this->extendedNames[] = $name;
		e107::getDb()->createQueryBuilder()->insert('user_extended_struct')->values(array(
			'user_extended_struct_name'       => $name,
			'user_extended_struct_text'       => 'Probe category',
			'user_extended_struct_type'       => 0,
			'user_extended_struct_parms'      => '',
			'user_extended_struct_values'     => '',
			'user_extended_struct_default'    => '',
			'user_extended_struct_read'       => e_UC_PUBLIC,
			'user_extended_struct_write'      => e_UC_MEMBER,
			'user_extended_struct_required'   => 0,
			'user_extended_struct_signup'     => 0,
			'user_extended_struct_applicable' => e_UC_MEMBER,
			'user_extended_struct_order'      => 0,
			'user_extended_struct_parent'     => 0,
		))->execute();
	}

	/**
	 * @param string $who visitor, member, owner or administrator
	 * @param int $ownerId the member the values belong to
	 * @param string $php echoes what to compare
	 * @return string what $php echoed while the site saw this viewer
	 */
	protected function seenBy($who, $ownerId, $php)
	{
		$rows = array(
			'visitor'       => 'array()',
			'member'        => "array('user_id' => " . ($ownerId + 1000) . ")",
			'owner'         => 'e107::user(' . $ownerId . ')',
			'administrator' => "array('user_admin' => 1) + e107::user(USERID)",
		);
		$signIn = 'e107::getUser()->setData(' . $rows[$who] . '); ';

		list($output) = $this->runInBootedCliDefining($this->viewerConstants($who, $ownerId), $signIn . "echo '@@'; " . $php . " echo '@@';");
		$output = implode("\n", $output);
		self::assertSame(1, preg_match('/@@(.*)@@/s', $output, $printed), $output);

		return $printed[1];
	}

	/**
	 * @param string $name the field's name, without user_
	 * @param int $ownerId the member the value belongs to
	 * @return string PHP that echoes what {USER_EXTENDED} and {USER_EUF} print of it, ## between them
	 */
	protected function profileShortcodes($name, $ownerId)
	{
		return "\$sc = e107::getScBatch('user'); \$sc->setVars(e107::user(" . $ownerId . ')); '
			. "echo e107::getParser()->parseTemplate('{USER_EXTENDED=" . $name . ".value." . $ownerId . "}', true), '##', "
			. "\$sc->sc_user_euf(array('field' => '" . $name . "'));";
	}

	/**
	 * Takes away every field and category added, and the member's values in them.
	 *
	 * @param int $ownerId the member the values belong to
	 * @return void
	 */
	protected function dropExtendedFields($ownerId)
	{
		$sql = e107::getDb();
		$ue = e107::getUserExt();

		foreach(array_unique($this->extendedNames) as $name)
		{
			$field = $sql->createQueryBuilder()->select('user_extended_struct_id')->from('user_extended_struct')
				->where('user_extended_struct_name', $name)->where('user_extended_struct_type', '!=', 0)
				->fetchOne();

			if($field)
			{
				$ue->user_extended_remove($field, $name);
			}

			$sql->createQueryBuilder()->delete('user_extended_struct')->where('user_extended_struct_name', $name)->execute();
		}

		$sql->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $ownerId)->execute();
		$this->extendedNames = array();
		e107::getUserStructure()->loadBatch(true);
	}

	/**
	 * @param string $who visitor, member, owner or administrator
	 * @param int $ownerId the member the values belong to
	 * @return array constants that make the booted child this viewer, rather than the main administrator a CLI run is
	 */
	private function viewerConstants($who, $ownerId)
	{
		if($who === 'visitor')
		{
			return self::VISITOR;
		}

		if($who === 'administrator')
		{
			return array();
		}

		return array(
			'USER' => true, 'USERID' => $who === 'owner' ? $ownerId : $ownerId + 1000, 'ADMIN' => false, 'ADMINPERMS' => '',
			'GUEST' => false, 'USERCLASS_LIST' => '253,251,0',
		);
	}
}
