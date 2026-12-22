<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Every shortcode that prints a member's extended field asks whether the viewer may see it.
 */
class extendedFieldVisibilityTest extends \Codeception\Test\Unit
{
	use \Test\ExtendedFieldViewers;
	use \Test\MemberRows;

	const FIELD = 'uevisibleprobe';

	const VALUE = 'Flat 4, 12 Example Road';

	/** A field's options with "Allow user to hide" on. */
	/** @var int */
	private $userId;

	protected function _before()
	{
		$this->userId = $this->haveMemberNamed('uevisibleprobe', 'uevisibleprobe');
	}

	protected function _after()
	{
		$this->dropExtendedFields($this->userId);
		$this->dropMemberRows();
	}

	/**
	 * @dataProvider viewers
	 * @param int $read the field's read class
	 * @param string $viewer visitor, member, owner or administrator
	 * @param bool $sees whether that viewer sees the value
	 */
	public function testBothProfileShortcodesKeepAValueToItsReaders($read, $viewer, $sees)
	{
		$this->haveValue(self::FIELD, 'text', $read, self::VALUE);
		$shown = $sees ? self::VALUE : '';

		self::assertSame($shown . '##' . $shown, $this->seenBy($viewer, $this->userId, $this->profileShortcodes(self::FIELD, $this->userId)));
	}

	/**
	 * @dataProvider viewers
	 * @param int $read the field's read class
	 * @param string $viewer visitor, member, owner or administrator
	 * @param bool $sees whether that viewer sees the value
	 */
	public function testTheUserModelKeepsAValueToItsReaders($read, $viewer, $sees)
	{
		$this->haveValue(self::FIELD, 'text', $read, self::VALUE);

		self::assertSame($sees ? self::VALUE : '', $this->seenBy($viewer, $this->userId,
			"e107::getConfig()->set('memberlist_access', e_UC_PUBLIC); e107::getUserStructure()->loadBatch(true); echo e107::getSystemUser(" . $this->userId . ")->getExtendedModel()->getValue('" . self::FIELD . "');"));
	}

	public function testAValueLeftBehindByADeletedMemberBelongsToNoVisitor()
	{
		$this->haveValue(self::FIELD, 'text', e_UC_READONLY, self::VALUE);

		self::assertSame('', $this->seenBy('visitor', $this->userId, "\$sc = e107::getScBatch('user'); "
			. "\$sc->setVars(array('user_id' => null) + e107::user(" . $this->userId . ")); echo \$sc->sc_user_euf(array('field' => '" . self::FIELD . "'));"));
	}

	/**
	 * @dataProvider viewers
	 * @param int $read the field's read class
	 * @param string $viewer visitor, member, owner or administrator
	 * @param bool $sees whether that viewer sees the value
	 */
	public function testACategoryWithTheFieldsNameLeavesTheValueToItsReaders($read, $viewer, $sees)
	{
		$this->haveValue(self::FIELD, 'text', $read, self::VALUE);
		$this->haveExtendedCategory(self::FIELD);
		$shown = $sees ? self::VALUE : '';

		self::assertSame($shown . '##' . $shown, $this->seenBy($viewer, $this->userId, $this->profileShortcodes(self::FIELD, $this->userId)));
	}

	/**
	 * @dataProvider hiddenOrRestricted
	 * @param int $read the field's read class
	 * @param string $hidden the member's user_hidden_fields
	 * @param string $viewer visitor, member, owner or administrator
	 * @param bool $sees whether that viewer sees the value
	 */
	public function testACommentKeepsItsAuthorsLocationToItsReaders($read, $hidden, $viewer, $sees)
	{
		$this->haveValue('location', 'text', $read, self::VALUE, self::$mayHide, str_replace('*', 'location', $hidden));

		$printed = $this->seenBy($viewer, $this->userId, "\$sc = e107::getScBatch('comment'); \$sc->setVars(array('comment_author_id' => " . $this->userId . ") + e107::user(" . $this->userId . ")); "
			. "echo \$sc->sc_location(), '##', \$sc->sc_comment_avatar();");
		list($location, $avatar) = explode('##', $printed);

		self::assertSame($sees ? 'Location: ' . self::VALUE : '', $location);
		self::assertSame($sees ? 1 : 0, substr_count($avatar, self::VALUE), 'the box behind the avatar: ' . $avatar);
	}

	/**
	 * @dataProvider hiddenOrRestricted
	 * @param int $read the field's read class
	 * @param string $hidden the member's user_hidden_fields
	 * @param string $viewer visitor, member, owner or administrator
	 * @param bool $sees whether that viewer sees the value
	 */
	public function testABirthdayShowsOnlyToItsReaders($read, $hidden, $viewer, $sees)
	{
		$this->haveValue('birthday', 'date', $read, '1980-02-03', self::$mayHide, str_replace('*', 'birthday', $hidden));

		$printed = $this->seenBy($viewer, $this->userId, "\$sc = e107::getScBatch('user'); \$sc->setVars(e107::user(" . $this->userId . ")); "
			. 'echo $sc->sc_user_birthday();');

		self::assertSame($sees ? '03.02.1980' : '<i>no information</i>', $printed);
	}

	/**
	 * @param string $name the field's name, without user_
	 * @param string $type the field's type, e.g. text
	 * @param int $read the class that may read it
	 * @param string $value the member's value in it
	 * @param string $parms the field's options
	 * @param string $hidden the member's user_hidden_fields
	 */
	private function haveValue($name, $type, $read, $value, $parms = '', $hidden = '')
	{
		$this->haveExtendedField($name, $type, $read, $parms);
		$this->haveExtendedValue($this->userId, $name, $value, $hidden);
	}

	/**
	 * @return array the field's read class, 251 being Read Only, the viewer, and whether they see the value
	 */
	public function viewers()
	{
		return array(
			'Read Only, a visitor'         => array(251, 'visitor', false),
			'Read Only, another member'    => array(251, 'member', false),
			'Read Only, the member'        => array(251, 'owner', true),
			'Read Only, an administrator'  => array(251, 'administrator', true),
			'members only, a visitor'      => array(253, 'visitor', false),
			'members only, another member' => array(253, 'member', true),
			'everyone, a visitor'          => array(0, 'visitor', true),
		);
	}

	/**
	 * @return array the field's read class, the member's hidden fields with * for the field's name, the viewer, and whether they see the value
	 */
	public function hiddenOrRestricted()
	{
		return array(
			'members only, a visitor'              => array(253, '', 'visitor', false),
			'members only, another member'         => array(253, '', 'member', true),
			'hidden by the member, another member' => array(253, '^user_*^', 'member', false),
			'hidden by the member, the member'     => array(253, '^user_*^', 'owner', true),
			'hidden, an administrator'             => array(253, '^user_*^', 'administrator', true),
			'Read Only, another member'            => array(251, '', 'member', false),
			'everyone, a visitor'                  => array(0, '', 'visitor', true),
		);
	}
}
