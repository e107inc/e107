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
class usersettings_shortcodesTest extends \Test\Unit
{
	const CHOOSABLE_CLASS = 120;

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
		$form = $this->settingsFormFor((string) self::CHOOSABLE_CLASS);

		self::assertSame(array('class' => array('')), $this->untouchedSubmission($this->withEveryBoxUnticked($form), 'class[]'));
	}

	public function testTheFormShownAgainAfterARefusedSaveKeepsTheEmptyEntry()
	{
		$form = $this->settingsFormFor((string) self::CHOOSABLE_CLASS, '');

		self::assertSame(array('class' => array('')), $this->untouchedSubmission($form, 'class[]'));
	}

	public function testAnUntouchedFormPostsTheHeldClassAfterTheEmptyEntry()
	{
		$posted = $this->untouchedSubmission($this->settingsFormFor((string) self::CHOOSABLE_CLASS), 'class[]');

		self::assertSame('', array_shift($posted['class']), 'the empty entry is posted first');
		self::assertSame(array(self::CHOOSABLE_CLASS), array_map('intval', $posted['class']), 'and the ticked box after it');
	}

	public function testAMemberHoldingNoClassOnOfferPostsNoClassListUntilTheyTickOne()
	{
		$posted = $this->untouchedSubmission($this->settingsFormFor(''), 'class[]');

		self::assertNotNull($posted, 'the class is offered as a box');
		self::assertArrayNotHasKey('class', $posted);
	}

	/**
	 * @param string $storedClasses the member's stored user_class
	 * @param string|null $shownClasses the list the form shows, as after a refused save; the stored one when null
	 * @return string {USERCLASSES} inside a form of its own
	 */
	private function settingsFormFor($storedClasses, $shownClasses = null)
	{
		$this->sc->setVars(array(
			'user_id'            => USERID,
			'user_baseclasslist' => $storedClasses,
			'user_class'         => $shownClasses === null ? $storedClasses : $shownClasses,
		));

		return '<form>'.$this->sc->sc_userclasses().'</form>';
	}

	/**
	 * @param string $form
	 * @return string the same form with no box ticked
	 */
	private function withEveryBoxUnticked($form)
	{
		$path = self::pageXPath($form);

		foreach($path->query("//input[@type='checkbox']") as $box)
		{
			$box->removeAttribute('checked');
		}

		return $path->document->saveHTML();
	}
}
