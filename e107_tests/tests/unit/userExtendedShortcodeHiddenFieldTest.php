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
	use \Test\ExtendedFieldViewers;

	const NAME = 'uehiddenprobe';

	const FIELD = 'uehiddenprobe';

	const VALUE = 'Flat 4, 12 Example Road';

	/** {@see userExtendedShortcodeHiddenFieldTest::$mayHide} with "Allow user to hide" off. */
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
		$this->dropExtendedFields($this->userId);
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
		$this->haveExtendedValue($this->userId, self::FIELD, self::VALUE, $hidden);

		self::assertSame(array($shown, $shown), $this->printedFor($viewer));
	}

	public function testAValueStaysHiddenWhenACategoryHasTheFieldsName()
	{
		$this->addField(self::$mayHide);
		$this->haveExtendedValue($this->userId, self::FIELD, self::VALUE, '^user_' . self::FIELD . '^');
		$this->haveExtendedCategory(self::FIELD);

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
		$this->addField(self::$mayHide);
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
		$this->haveExtendedField(self::FIELD, 'text', e_UC_PUBLIC, $parms);
	}

	/**
	 * @param string $viewer visitor, member, owner or administrator
	 * @return string[] what {USER_EXTENDED} and {USER_EUF} print for that viewer
	 */
	private function printedFor($viewer)
	{
		return explode('##', $this->seenBy($viewer, $this->userId, $this->profileShortcodes(self::FIELD, $this->userId)));
	}

	/**
	 * @return array the field's options, the member's hidden fields, the viewer, and what that viewer sees
	 */
	public function views()
	{
		$hidden = '^user_' . self::FIELD . '^';

		return array(
			'a visitor, hidden'                                   => array(self::$mayHide, $hidden, 'visitor', ''),
			'another member, hidden'                              => array(self::$mayHide, $hidden, 'member', ''),
			'another member, hidden, options in the older form'   => array(self::OLDER_PARMS, $hidden, 'member', ''),
			'its owner, hidden'                                   => array(self::$mayHide, $hidden, 'owner', self::VALUE),
			'an administrator, hidden'                            => array(self::$mayHide, $hidden, 'administrator', self::VALUE),
			'another member, not hidden'                          => array(self::$mayHide, '', 'member', self::VALUE),
			'another member, hidden before the option was turned off' => array(self::EDITOR_PARMS_NO_HIDE, $hidden, 'member', self::VALUE),
		);
	}
}
