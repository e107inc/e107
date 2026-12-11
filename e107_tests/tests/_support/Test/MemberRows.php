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
 * Members a unit test plants under a display name of its choosing, and takes away again.
 */
trait MemberRows
{
	/** @var int[] the id of every member planted */
	private $memberRows = array();

	/**
	 * @param string $name the display name, stored as given
	 * @param string $loginName a login name no other test uses
	 * @param int|null $joined when the member joined, now when null
	 * @return int the member's id
	 */
	protected function haveMemberNamed($name, $loginName, $joined = null)
	{
		$sql = e107::getDb();
		$cleared = $sql->createQueryBuilder()->delete('user')->where('user_loginname', $loginName)->execute();
		self::assertSame('', PlantedRows::refusal($sql, $cleared), 'the fixture could not clear an earlier '.$loginName);

		$id = (int) $sql->insert('user', array(
			'user_name'      => $name,
			'user_loginname' => $loginName,
			'user_password'  => '',
			'user_email'     => $loginName.'@example.invalid',
			'user_join'      => $joined === null ? time() : (int) $joined,
			'user_ban'       => 0,
		));
		self::assertNotEmpty($id, 'the fixture could not plant '.$loginName);

		$this->memberRows[] = $id;

		return $id;
	}

	/**
	 * @return string a display name a social sign-in could store before 2.3.14: markup, a quote, and text that reads as link parameters
	 */
	protected static function storedName()
	{
		return "<name-x>as stored</name-x>' data-name-x='&user_id=1'><name-x>";
	}

	/**
	 * @return string {@see MemberRows::storedName()} as text
	 */
	protected static function storedNameAsText()
	{
		return '&lt;name-x&gt;as stored&lt;/name-x&gt;&#039; data-name-x=&#039;&amp;user_id=1&#039;&gt;&lt;name-x&gt;';
	}

	/**
	 * Takes away every member {@see MemberRows::haveMemberNamed()} planted and fails the test if the delete fails; call it last in _after().
	 *
	 * @return void
	 */
	protected function dropMemberRows()
	{
		$failed = PlantedRows::delete(e107::getDb(), 'user', 'user_id', $this->memberRows);
		$this->memberRows = array();

		self::assertSame('', $failed, 'The case left members behind');
	}
}
