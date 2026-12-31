<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {USERCLASSES} lets a member leave the last userclass they chose, and leaves a save that touches no class without a class list (#5159).
 */
class usersettings_shortcodesTest extends \Codeception\Test\Unit
{
	use \Test\HtmlAttributes;
	use \Test\UserClasses;

	const CHOOSABLE_CLASS = 120;

	const POSTED_UNTOUCHED = "//input[@name='class[]'][@type='hidden' or @checked]/@value";

	const POSTED_WITH_EVERY_BOX_UNTICKED = "//input[@name='class[]'][@type='hidden']/@value";

	const OFFERED = "//input[@name='class[]'][@type='checkbox']/@value";

	/** @var usersettings_shortcodes */
	private $sc;

	/** @var bool */
	private $hadUserclassGlobal = false;

	/** @var mixed */
	private $savedUserclassGlobal;

	/** @var callable|null */
	private $restoreClasses;

	public function _before()
	{
		require_once(e_CORE.'shortcodes/batch/usersettings_shortcodes.php');

		$this->hadUserclassGlobal = array_key_exists('e_userclass', $GLOBALS);
		$this->savedUserclassGlobal = $this->hadUserclassGlobal ? $GLOBALS['e_userclass'] : null;
		$GLOBALS['e_userclass'] = e107::getUserClass();

		\Test\CommandLineClasses::judge();

		$this->restoreClasses = $this->withUserClasses(array(array(
			'userclass_id'          => self::CHOOSABLE_CLASS,
			'userclass_name'        => 'Choosable',
			'userclass_description' => 'fixture',
			'userclass_editclass'   => e_UC_MEMBER,
			'userclass_parent'      => e_UC_PUBLIC,
			'userclass_accum'       => (string) self::CHOOSABLE_CLASS,
			'userclass_visibility'  => e_UC_PUBLIC,
			'userclass_type'        => 0,
			'userclass_icon'        => '',
			'userclass_perms'       => '',
		)));

		$this->sc = new usersettings_shortcodes();
	}

	public function _after()
	{
		if($this->restoreClasses !== null)
		{
			call_user_func($this->restoreClasses);
		}

		\Test\CommandLineClasses::restore();

		if($this->hadUserclassGlobal)
		{
			$GLOBALS['e_userclass'] = $this->savedUserclassGlobal;
		}
		else
		{
			unset($GLOBALS['e_userclass']);
		}
	}

	public function testUntickingEveryBoxStillPostsTheClassList()
	{
		$html = $this->userclassesFor((string) self::CHOOSABLE_CLASS);

		self::assertSame(array(''), $this->attributesOf($html, self::POSTED_WITH_EVERY_BOX_UNTICKED));
	}

	public function testTheFormShownAgainAfterARefusedSaveKeepsTheEmptyEntry()
	{
		$html = $this->userclassesFor((string) self::CHOOSABLE_CLASS, '');

		self::assertSame(array(''), $this->attributesOf($html, self::POSTED_UNTOUCHED));
	}

	public function testAnUntouchedFormPostsTheHeldClassAfterTheEmptyEntry()
	{
		$posted = $this->attributesOf($this->userclassesFor((string) self::CHOOSABLE_CLASS), self::POSTED_UNTOUCHED);

		self::assertSame('', array_shift($posted), 'the empty entry is posted first');
		self::assertSame(array(self::CHOOSABLE_CLASS), array_map('intval', $posted), 'and the ticked box after it');
	}

	public function testAMemberHoldingNoClassOnOfferPostsNoClassListUntilTheyTickOne()
	{
		$html = $this->userclassesFor('');

		self::assertContains(self::CHOOSABLE_CLASS, array_map('intval', $this->attributesOf($html, self::OFFERED)), 'the class is offered as a box');
		self::assertSame(array(), $this->attributesOf($html, self::POSTED_UNTOUCHED));
	}

	/**
	 * @param string $storedClasses the member's stored user_class
	 * @param string|null $shownClasses the list the form shows, as after a refused save; the stored one when null
	 * @return string
	 */
	private function userclassesFor($storedClasses, $shownClasses = null)
	{
		$this->sc->setVars(array(
			'user_id'            => USERID,
			'user_baseclasslist' => $storedClasses,
			'user_class'         => $shownClasses === null ? $storedClasses : $shownClasses,
		));

		return (string) $this->sc->sc_userclasses();
	}
}
