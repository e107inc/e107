<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A value whose owner ticked "Hide from users" shows only to its owner and to administrators, on every shortcode that prints a member's fields.
 */
class userExtendedShortcodeHiddenFieldTest extends \Test\Unit
{
	const NAME = 'uehiddenprobe';

	const FIELD = 'uehiddenprobe';

	const VALUE = 'Flat 4, 12 Example Road';

	/** A field's options as the field editor stores them, "Allow user to hide" on: include text, pattern, pattern message, hide, placeholder, help tip. */
	const EDITOR_PARMS = '^,^^,^^,^1^,^^,^';

	/** The same options with "Allow user to hide" off. */
	const EDITOR_PARMS_NO_HIDE = '^,^^,^^,^0^,^^,^';

	/** The four options stored before the placeholder and the help tip were added. */
	const OLDER_PARMS = '^,^^,^^,^1';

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
			->where('user_extended_struct_name', self::FIELD)->where('user_extended_struct_type', '!=', 0)
			->fetchOne();

		if($field)
		{
			e107::getUserExt()->user_extended_remove($field, self::FIELD);
		}

		e107::getDb()->createQueryBuilder()->delete('user_extended_struct')->where('user_extended_struct_name', self::FIELD)->execute();
		e107::getDb()->createQueryBuilder()->delete('user_extended')->where('user_extended_id', $this->userId)->execute();
		e107::getDb()->createQueryBuilder()->delete('user')->where('user_id', $this->userId)->execute();
	}

	/**
	 * @dataProvider views
	 * @param string $parms the field's stored options
	 * @param string $hidden the member's user_hidden_fields
	 * @param string $viewer visitor, member, owner or administrator
	 * @param string $shown what each shortcode prints
	 */
	public function testAHiddenValueShowsOnlyToItsOwnerAndAdministrators($parms, $hidden, $viewer, $shown)
	{
		$this->addField($parms);
		$this->storeValue($hidden);

		self::assertSame(array($shown, $shown), $this->printedFor($viewer));
	}

	public function testAValueStaysHiddenWhenACategoryHasTheFieldsName()
	{
		$this->addField(self::EDITOR_PARMS);
		$this->storeValue('^user_' . self::FIELD . '^');
		e107::getDb()->createQueryBuilder()->insert('user_extended_struct')->values(array(
			'user_extended_struct_name'       => self::FIELD,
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

		self::assertSame(array('', ''), $this->printedFor('member'));
	}

	/**
	 * @dataProvider saves
	 * @param string $posted the extended field the settings form sends
	 * @param array $boxes the hide boxes ticked on it
	 * @param string $stored user_hidden_fields after the save
	 */
	public function testSavingTheFormChangesOnlyTheFlagsOfTheFieldsItSends($posted, array $boxes, $stored)
	{
		$this->addField(self::EDITOR_PARMS);
		$ue = new e107_user_extended;

		$saved = $ue->userExtendedValidateAll(array($posted => 'anything'), $boxes, false, '^user_' . self::FIELD . '^');

		self::assertSame($stored, $saved['data']['user_hidden_fields']);
	}

	/**
	 * @return array the field sent, the boxes ticked, and the flags stored where the member had hidden {@see userExtendedShortcodeHiddenFieldTest::FIELD}
	 */
	public function saves()
	{
		$field = 'user_' . self::FIELD;

		return array(
			'a form without the hidden field'   => array('user_uenotshown', array(), '^' . $field . '^'),
			'the hidden field, box still ticked' => array($field, array($field => 1), '^' . $field . '^'),
			'the hidden field, box unticked'     => array($field, array(), ''),
		);
	}

	/**
	 * @param string $parms the field's stored options
	 */
	private function addField($parms)
	{
		$ue = e107::getUserExt();
		$ue->user_extended_add(self::FIELD, 'Probe', EUF_TEXT, $parms, '', '', 0, e_UC_PUBLIC, e_UC_PUBLIC, e_UC_MEMBER);
		self::assertNotEmpty($ue->user_extended_field_exist(self::FIELD), 'The field was not added, so nothing below can be trusted.');
	}

	/**
	 * @param string $hidden the member's user_hidden_fields
	 */
	private function storeValue($hidden)
	{
		e107::getDb()->createQueryBuilder()->insert('user_extended')->values(array(
			'user_extended_id'       => $this->userId,
			'user_hidden_fields'     => $hidden,
			'user_' . self::FIELD    => self::VALUE,
		))->execute();
	}

	/**
	 * @param string $viewer visitor, member, owner or administrator
	 * @return string[] what {USER_EXTENDED} and {USER_EUF} print for that viewer
	 */
	private function printedFor($viewer)
	{
		$php = $this->signedInAs($viewer) . "\$sc = e107::getScBatch('user'); \$sc->setVars(e107::user(" . $this->userId . ")); ";
		$php .= "echo '@@', e107::getParser()->parseTemplate('{USER_EXTENDED=" . self::FIELD . ".value." . $this->userId . "}', true), '@@'; ";
		$php .= "echo '##', \$sc->sc_user_euf(array('field' => '" . self::FIELD . "')), '##'; ";
		list($output) = $this->runInBootedCliDefining($this->viewer($viewer), $php);
		$output = implode("\n", $output);

		self::assertSame(1, preg_match('/@@(.*?)@@.*?##(.*?)##/s', $output, $printed), $output);

		return array($printed[1], $printed[2]);
	}

	/**
	 * @return array the field's options, the member's hidden fields, the viewer, and what that viewer sees
	 */
	public function views()
	{
		$hidden = '^user_' . self::FIELD . '^';

		return array(
			'a visitor, hidden'                                   => array(self::EDITOR_PARMS, $hidden, 'visitor', ''),
			'another member, hidden'                              => array(self::EDITOR_PARMS, $hidden, 'member', ''),
			'another member, hidden, options in the older form'   => array(self::OLDER_PARMS, $hidden, 'member', ''),
			'its owner, hidden'                                   => array(self::EDITOR_PARMS, $hidden, 'owner', self::VALUE),
			'an administrator, hidden'                            => array(self::EDITOR_PARMS, $hidden, 'administrator', self::VALUE),
			'another member, not hidden'                          => array(self::EDITOR_PARMS, '', 'member', self::VALUE),
			'another member, hidden before the option was turned off' => array(self::EDITOR_PARMS_NO_HIDE, $hidden, 'member', self::VALUE),
		);
	}

	/**
	 * @param string $who visitor, member, owner or administrator
	 * @return string PHP that makes {@see e107::getUser()} answer as this viewer in the booted child
	 */
	private function signedInAs($who)
	{
		$rows = array(
			'visitor'       => 'array()',
			'member'        => "array('user_id' => " . ($this->userId + 1000) . ")",
			'owner'         => 'e107::user(' . $this->userId . ')',
			'administrator' => "array('user_admin' => 1) + e107::user(USERID)",
		);

		return 'e107::getUser()->setData(' . $rows[$who] . '); ';
	}

	/**
	 * @param string $who visitor, member, owner or administrator
	 * @return array constants that make the booted child this viewer, rather than the main administrator a CLI run is
	 */
	private function viewer($who)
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
			'USER' => true, 'USERID' => $who === 'owner' ? $this->userId : $this->userId + 1000, 'ADMIN' => false, 'ADMINPERMS' => '',
			'GUEST' => false, 'USERCLASS_LIST' => '253,251,0',
		);
	}
}
