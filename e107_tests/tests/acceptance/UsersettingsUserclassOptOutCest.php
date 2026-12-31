<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A member who joined a userclass on usersettings.php can leave it there again, the last one they hold included (#5159).
 *
 * @see e107_core/shortcodes/batch/usersettings_shortcodes.php  usersettings_shortcodes::sc_userclasses()
 */
class UsersettingsUserclassOptOutCest
{
	const MEMBER_PASS = 'Member1Pass!';

	/** NEWSLETTER: a class every stock site has, which any member may join or leave. */
	const CHOOSABLE_CLASS = 3;

	/** e_UC_NEWUSER, which an account holds through its probation and cannot choose for itself. */
	const PROBATIONARY_CLASS = 247;

	const SAVE_BUTTON = "input[name='updatesettings']";

	public function aMemberCanLeaveTheOnlyClassTheyJoined(AcceptanceTester $I)
	{
		$I->wantTo('Leave the only userclass I joined myself');

		$memberId = $this->haveMemberSignedIn($I, 'optoutleaver', array());

		$this->saveSettingsWithTheBox($I, true);
		$I->assertContains((string) self::CHOOSABLE_CLASS, $I->grabStoredClassesOf($memberId), 'ticking the box did not join the class');

		$this->saveSettingsWithTheBox($I, false);
		$I->assertNotContains((string) self::CHOOSABLE_CLASS, $I->grabStoredClassesOf($memberId), 'unticking the last box did not leave the class');
	}

	public function aMemberCanLeaveTheClassByResubmittingAFormARefusedSaveShowed(AcceptanceTester $I)
	{
		$I->wantTo('Leave a userclass by resubmitting the form my refused save showed me again');

		$memberId = $this->haveMemberSignedIn($I, 'optoutretrier', array('user_class' => (string) self::CHOOSABLE_CLASS));

		$this->saveSettingsWithTheBox($I, false, array('password1' => 'Mismatch1!', 'password2' => 'Mismatch2!'));
		$I->assertContains((string) self::CHOOSABLE_CLASS, $I->grabStoredClassesOf($memberId), 'the refused save changed the classes');
		$I->dontSeeCheckboxIsChecked($this->theBox($I));

		$I->click(self::SAVE_BUTTON);
		$I->assertNotContains((string) self::CHOOSABLE_CLASS, $I->grabStoredClassesOf($memberId), 'the resubmitted form did not leave the class');
	}

	public function aSaveThatTouchesNoClassKeepsTheStoredClasses(AcceptanceTester $I)
	{
		$I->wantTo('Save my settings without my probationary class being dropped');

		$memberId = $this->haveMemberSignedIn($I, 'optoutnewcomer', array('user_class' => (string) self::PROBATIONARY_CLASS));

		$this->saveSettingsWithTheBox($I, false);
		$I->assertSame(array((string) self::PROBATIONARY_CLASS), $I->grabStoredClassesOf($memberId));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $name
	 * @param array $row columns to set differently
	 * @return int user_id
	 */
	private function haveMemberSignedIn(AcceptanceTester $I, $name, array $row)
	{
		$memberId = $I->haveMember($name, self::MEMBER_PASS, $row);
		$I->loginAsMember($name, self::MEMBER_PASS);

		return $memberId;
	}

	/**
	 * Submit the settings form as the browser renders it, with the class's box ticked or not and everything else as shown.
	 *
	 * @param AcceptanceTester $I
	 * @param bool $ticked
	 * @param array $fields further fields to fill in, by name
	 * @return void
	 */
	private function saveSettingsWithTheBox(AcceptanceTester $I, $ticked, array $fields = array())
	{
		$I->amOnPage('/usersettings.php');

		if($ticked)
		{
			$I->checkOption($this->theBox($I));
		}
		else
		{
			$I->uncheckOption($this->theBox($I));
		}

		foreach($fields as $name => $value)
		{
			$I->fillField($name, $value);
		}

		$I->click(self::SAVE_BUTTON);
	}

	/**
	 * @param AcceptanceTester $I
	 * @return string the selector of the class's box on the page shown
	 */
	private function theBox(AcceptanceTester $I)
	{
		$boxes = "input[type=checkbox][name='class[]']";

		$values = array_filter($I->grabMultiple($boxes, 'value'), function ($value)
		{
			return (int) $value === self::CHOOSABLE_CLASS;
		});
		$I->assertCount(1, $values, 'the settings form offers the class as one box');

		return $boxes."[value='".reset($values)."']";
	}
}
