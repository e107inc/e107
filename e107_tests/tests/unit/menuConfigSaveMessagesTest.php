<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Covers what the menu configuration screens tell an administrator about a save.
 *
 * A refused save never reaches storage: {@see e_pref::save()} refuses before
 * it writes, and no screen logs anything once it has been refused. A save
 * that goes through has its preference row put back as it was found.
 *
 * @see https://github.com/e107inc/e107/issues/6196
 * @see https://github.com/e107inc/e107/issues/6343
 */
class menuConfigSaveMessagesTest extends \Test\Unit
{
	/** The class the message handler puts on a success box, {@see eMessage::formatMessage()}. */
	const SUCCESS_BOX = 'alert-success';

	/** Refuses the save. The screens cannot tell one refusal from another, and this is the one a test can provoke without breaking the database. */
	const SEED_FAILED_SAVE = "e107::getConfig('menu')->addValidationError('forced by menuConfigSaveMessagesTest'); ";

	/** A login menu form carrying values for every field the screen reads. */
	const POST_LOGIN_MENU = "\$_POST['pref'] = array('new_news' => '1', 'new_comments' => '1', 'new_members' => '1'); \$_POST['external_stats'] = array('menuConfigSaveMessagesTest' => 1); ";

	/** The online menu form, carrying a caption. */
	const POST_ONLINE_MENU = "\$_POST['online_caption'] = 'menuConfigSaveMessagesTest'; ";

	public function testLoginMenuScreenDoesNotAnnounceSuccessWhenTheSaveFailed()
	{
		$page = $this->submitScreen('login_menu/config.php', self::SEED_FAILED_SAVE.self::POST_LOGIN_MENU);

		$this->assertSame(0, substr_count($page, self::SUCCESS_BOX),
			"The login menu screen must not report a save that failed as saved (#6196).\n".$page);
	}

	public function testOnlineMenuScreenDoesNotAnnounceSuccessWhenTheSaveFailed()
	{
		$page = $this->submitScreen('online/config.php', self::SEED_FAILED_SAVE.self::POST_ONLINE_MENU);

		$this->assertSame(0, substr_count($page, self::SUCCESS_BOX),
			"The online menu screen must not report a save that failed as saved (#6196).\n".$page);
	}

	public function testCommentMenuScreenReportsOneSaveOnce()
	{
		$page = $this->submitScreen('comment_menu/config.php', "\$_POST['update_menu'] = LAN_UPDATE; \$_POST['comment_postfix'] = '".__FUNCTION__."'; ",
			$this->keepStoredPrefs('menu_pref', e107::getConfig('menu')));

		$this->assertSame(1, self::successMessageCount($page), "The comment menu screen must report one save once.\n".$page);
	}

	/**
	 * @return array PHP storing preferences before the screen loads, then the class of the box that reports the save
	 */
	public function blogCalendarSaves()
	{
		return array(
			'saved'     => array('', self::SUCCESS_BOX),
			'unchanged' => array("e107::getConfig()->set('blogcal_mpr', 4)->set('blogcal_padding', 7)->save(false, true, false); ", 'alert-info'),
		);
	}

	/**
	 * @dataProvider blogCalendarSaves
	 * @param string $stored
	 * @param string $box
	 */
	public function testBlogCalendarScreenReportsItsSaveAtTheTopOfItsOwnPanel($stored, $box)
	{
		e107::includeLan(e_PLUGIN.'blogcalendar_menu/languages/English.php');

		$page = $this->submitScreen('blogcalendar_menu/config.php', $stored."\$_POST['blogcal_mpr'] = 4; \$_POST['blogcal_padding'] = 7; ",
			$this->keepStoredCorePrefs());

		$caption = strrpos($page, BLOGCAL_CONF4);
		$message = strpos($page, $box);
		$form = strpos($page, "name='menu_conf_form'");

		$this->assertNotFalse($message, "The blog calendar screen did not report its save.\n".$page);
		$this->assertNotFalse($caption, "The blog calendar screen did not title its panel.\n".$page);
		$this->assertGreaterThan($caption, $message, "The blog calendar screen reports its save above its own panel.\n".$page);
		$this->assertLessThan($form, $message, "The blog calendar screen reports its save below its form.\n".$page);
	}

	/**
	 * @param string $page what a screen wrote
	 * @return int how many success messages the page shows, counting each message a box lists
	 */
	private static function successMessageCount($page)
	{
		$count = 0;

		foreach(self::messageBoxes($page) as $box)
		{
			if($box[0] === 'success')
			{
				$count += max(1, substr_count($box[1], "class='s-message-item'"));
			}
		}

		return $count;
	}

	/**
	 * Posts the screen's own save button and returns what the administrator would have read.
	 *
	 * @param string $screen path under e107_plugins
	 * @param string $seed PHP setting up preferences and post data before the screen is loaded
	 * @param callable|null $restore puts back what a save that went through stored, once the screen has run
	 * @return string everything the screen wrote
	 */
	private function submitScreen($screen, $seed, $restore = null)
	{
		try
		{
			$page = $this->openAdminPage('e107_plugins/'.$screen, '', '0', "\$_POST['update_menu'] = 1; ".$seed);
		}
		finally
		{
			if($restore !== null)
			{
				$restore();
			}
		}

		$this->assertStringContainsString('update_menu', $page,
			"The screen did not render its form, so what it did or did not say proves nothing.\n".$page);

		return $page;
	}
}
