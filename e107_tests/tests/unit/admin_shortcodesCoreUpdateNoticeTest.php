<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {ADMIN_UPDATE} builds the core-update notice from the release feed, so what the feed sent reaches the dropdown and the bell's copy only encoded.
 */
class admin_shortcodesCoreUpdateNoticeTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;

	/** @var admin_shortcodes */
	private $sc;

	/** @var ecache the cache as found, restored in _after() */
	private $savedCache;

	/** @var callable puts the check_updates pref back, called in _after() */
	private $restorePrefs;

	protected function _before()
	{
		e107::coreLan('admin', true);

		require_once(e_CORE.'shortcodes/batch/admin_shortcodes.php');

		$this->sc = $this->make('admin_shortcodes');
		$this->savedCache = e107::getCache();
		$this->restorePrefs = $this->withCorePrefs(array('check_updates' => 1));
	}

	protected function _after()
	{
		e107::setRegistry('core/e107/singleton/ecache', $this->savedCache);
		call_user_func($this->restorePrefs);
		eHelper::clearSystemNotification('sc_admin_update');
	}

	/**
	 * Makes the Update_core cache entry the given feed row, so the shortcode never reaches the network.
	 *
	 * @param array $row
	 */
	private function feedSends(array $row)
	{
		$cached = e107::serialize($row, 'json');

		e107::setRegistry('core/e107/singleton/ecache', $this->make('ecache', array(
			'retrieve' => function($CacheTag, $MaximumAge = false, $ForcedCheck = false, $syscache = false) use ($cached)
			{
				return ($CacheTag === 'Update_core') ? $cached : false;
			},
		)));
	}

	/**
	 * @return string the bell's copy of the notice
	 */
	private function bellCopy()
	{
		$notifications = eHelper::getSystemNotification();

		$this->assertArrayHasKey('sc_admin_update', $notifications, 'The notice never reached the bell.');

		return $notifications['sc_admin_update']['message'];
	}

	public function testTheNoticeRendersWhatTheFeedShipsAsItDid()
	{
		$this->feedSends(array('version' => '2.4.0', 'url' => 'https://e107.org/download', 'infourl' => 'https://e107.org/release-notes'));

		$dropdown = (string) $this->sc->sc_admin_update();

		$this->assertStringContainsString('<li><a href="https://e107.org/download" rel="external">', $dropdown);
		$this->assertStringContainsString('<li><a href="https://e107.org/release-notes" rel="external">', $dropdown);
		$this->assertStringContainsString("<a class='text-info' href='https://e107.org/download' target='_blank'>", $this->bellCopy());
		$this->assertStringContainsString('2.4.0', $dropdown);
	}

	public function testTheNoticeEncodesWhatTheFeedSent()
	{
		$this->feedSends(array('version' => '2.4.0<b>', 'url' => 'https://e107.org/download?a="b\'c', 'infourl' => 'https://e107.org/release-notes?a="b\'c'));

		$dropdown = (string) $this->sc->sc_admin_update();

		foreach(array('dropdown' => $dropdown, 'bell' => $this->bellCopy()) as $copy => $markup)
		{
			$this->assertStringContainsString('2.4.0&lt;b&gt;', $markup, 'The '.$copy.' wrote the version as markup.');
			$this->assertStringContainsString('https://e107.org/download?a=&quot;b&#039;c', $markup, 'The '.$copy.' let the download address close its attribute.');
		}

		$this->assertStringContainsString('https://e107.org/release-notes?a=&quot;b&#039;c', $dropdown, 'The dropdown let the release notes address close its attribute.');
	}

	public function testTheNoticeLinksNoScriptReleaseNotesAddress()
	{
		$this->feedSends(array('version' => '2.4.0', 'url' => 'https://e107.org/download', 'infourl' => 'javascript:alert(2)'));

		$dropdown = (string) $this->sc->sc_admin_update();

		$this->assertStringContainsString('href="https://e107.org/download"', $dropdown, 'The notice did not render, so the assertion below proves nothing.');
		$this->assertStringNotContainsString('javascript:', $dropdown);
	}

	/**
	 * @return array feed rows that leave nothing to offer, the second because a scheme that runs script is no download address
	 */
	public function feedRowsWithNoDownloadAddress()
	{
		return array(
			'no download address'       => array(array('version' => '2.4.0', 'infourl' => 'https://e107.org/release-notes')),
			'a script download address' => array(array('version' => '2.4.0', 'url' => 'javascript:alert(1)', 'infourl' => 'https://e107.org/release-notes')),
		);
	}

	/**
	 * @dataProvider feedRowsWithNoDownloadAddress
	 */
	public function testAFeedRowWithNoDownloadAddressRendersNothingAndClearsTheBell(array $row)
	{
		eHelper::addSystemNotification('sc_admin_update', 'A notice from an earlier request.');
		$this->feedSends($row);

		$this->assertNull($this->sc->sc_admin_update());
		$this->assertArrayNotHasKey('sc_admin_update', eHelper::getSystemNotification(), 'A core-update notice outlived the update it announced.');
	}

	public function testTheCoreUpdateShortcodeEncodesTheVersionTheFeedSent()
	{
		$icon = (string) $this->sc->cronUpdateRender('icon', '2.4.0<b>');
		$this->sc->cronUpdateRender('alert', '2.4.0<b>');
		$alert = e107::getMessage()->render();

		foreach(array('icon' => $icon, 'alert' => $alert) as $form => $markup)
		{
			$this->assertStringContainsString('v2.4.0&lt;b&gt;', $markup, 'The '.$form.' form wrote the version as markup.');
		}
	}
}
