<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {USER_EXTENDED} shows a field's value only to a viewer in the field's read class, whichever classes the user it belongs to is in.
 */
class userExtendedShortcodeReadClassTest extends \Test\Unit
{
	const NAME = 'uereadprobe';

	const FIELD = 'uereadprobe';

	const VALUE = 'Flat 4, 12 Example Road';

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
		$field = e107::getDb()->createQueryBuilder()->select('user_extended_struct_id')->from('user_extended_struct')
			->where('user_extended_struct_name', self::FIELD)
			->fetchOne();

		if($field)
		{
			e107::getUserExt()->user_extended_remove($field, self::FIELD);
		}

		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $this->userId)->execute();
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
	}

	/**
	 * @dataProvider viewers
	 * @param int $read the field's read class
	 * @param array $viewer constants that make the booted child this viewer, rather than the main administrator a CLI run is
	 * @param string $shown what the shortcode prints
	 */
	public function testTheValueShowsOnlyToAViewerInTheReadClass($read, array $viewer, $shown)
	{
		$ue = e107::getUserExt();
		$ue->user_extended_add(self::FIELD, 'Probe', EUF_TEXT, '', '', '', 0, $read, $read, e_UC_MEMBER);
		self::assertNotEmpty($ue->user_extended_field_exist(self::FIELD), 'The field was not added, so nothing below can be trusted.');
		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array('user_extended_id' => $this->userId, 'user_' . self::FIELD => self::VALUE))->execute();

		$php = "echo '@@', e107::getParser()->parseTemplate('{USER_EXTENDED=" . self::FIELD . ".value." . $this->userId . "}', true), '@@'; ";
		list($output) = $this->runInBootedCliDefining($viewer, $php);

		self::assertStringContainsString('@@' . $shown . '@@', implode("\n", $output));
	}

	/**
	 * @return array a read class of e_UC_MEMBER (253) or e_UC_PUBLIC (0), the viewer, and what that viewer sees of a member's value
	 */
	public function viewers()
	{
		$visitor = array('USER' => false, 'USERID' => 0, 'ADMIN' => false, 'ADMINPERMS' => '', 'GUEST' => true, 'USERCLASS_LIST' => '252,251,0');

		return array(
			'a visitor, of a field for members'              => array(253, $visitor, ''),
			'a visitor, of a field for everyone'             => array(0, $visitor, self::VALUE),
			'the main administrator, of a field for members' => array(253, array(), self::VALUE),
		);
	}
}
