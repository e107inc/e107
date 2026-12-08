<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * The catalogue's ids, the addresses it hands the gate (the ones e107 requested before there was a gate), and the row it keeps on each endpoint for the administrator.
 */
class EndpointsTest extends \Test\Unit
{
	public function testEveryEndpointIsListedOnce()
	{
		$endpoints = new Endpoints();

		self::assertSame(array(
			'update-check',
			'news-feed',
			'plugin-feed',
			'theme-feed',
			'addon-catalogue',
			'addon-download',
			'language-pack-list',
			'language-pack-download',
			'github-sync',
		), $endpoints->ids());
	}

	/**
	 * @return array
	 */
	public function requests()
	{
		return array(
			'the stable update check'  => array('update-check', array(), 'https://e107.org/releases.php'),
			'the preview update check' => array('update-check', array('channel' => 'preview'), 'https://e107.org/releases.php?channel=preview'),
			'the news feed'            => array('news-feed', array(), 'https://e107.org/adminfeed'),
			'the plugin feed'          => array('plugin-feed', array('limit' => 3, 'type' => 'plugin'), 'https://e107.org/feed/?limit=3&type=plugin'),
			'the theme feed'           => array('theme-feed', array('limit' => 3, 'type' => 'theme'), 'https://e107.org/feed/?limit=3&type=theme'),
			'the language pack list'   => array('language-pack-list', array('ver' => '2.4.0'), 'https://e107.org/languagepacks.xml?ver=2.4.0'),
			'a version nobody named'   => array('language-pack-list', array('ver' => ''), 'https://e107.org/languagepacks.xml?ver='),
		);
	}

	/**
	 * @dataProvider requests
	 * @param string $id
	 * @param array $query
	 * @param string $address
	 */
	public function testAnAddressIsTheOneRequestedBeforeTheGate($id, array $query, $address)
	{
		$endpoints = new Endpoints();

		self::assertSame($address, $endpoints->address($id, $query));
	}

	public function testTheQuerySeparatorIgnoresTheOutputSetting()
	{
		$saved = ini_set('arg_separator.output', '&amp;');

		try
		{
			$endpoints = new Endpoints();

			self::assertSame('https://e107.org/feed/?limit=3&type=plugin', $endpoints->address('plugin-feed', array('limit' => 3, 'type' => 'plugin')));
		}
		finally
		{
			ini_set('arg_separator.output', $saved);
		}
	}

	public function testAnOverrideReplacesTheAddressOfItsEndpointAlone()
	{
		$endpoints = new Endpoints(array(
			'news-feed'   => 'https://mirror.example/adminfeed',
			'plugin-feed' => 'https://mirror.example/feed.php?source=e107',
		));

		self::assertSame('https://mirror.example/adminfeed', $endpoints->address('news-feed'));
		self::assertSame('https://mirror.example/feed.php?source=e107?limit=3&type=plugin', $endpoints->address('plugin-feed', array('limit' => 3, 'type' => 'plugin')), 'the query is appended as it always was, whatever the override holds');
		self::assertSame('https://e107.org/feed/?limit=3&type=theme', $endpoints->address('theme-feed', array('limit' => 3, 'type' => 'theme')));
		self::assertSame('https://e107.org/releases.php', $endpoints->address('update-check'));
	}

	/**
	 * @return array
	 */
	public function idsWithoutAnAddress()
	{
		return array(
			'the add-on catalogue'      => array('addon-catalogue'),
			'an add-on download'        => array('addon-download'),
			'a language pack download'  => array('language-pack-download'),
			'the GitHub sync'           => array('github-sync'),
			'no endpoint at all'        => array('no-such-endpoint'),
			'nothing'                   => array(''),
			'not a name'                => array(array('update-check')),
		);
	}

	/**
	 * @dataProvider idsWithoutAnAddress
	 * @param mixed $id
	 */
	public function testAnIdWithoutAnAddressIsRefused($id)
	{
		$endpoints = new Endpoints(array('addon-catalogue' => 'https://mirror.example/service', 'no-such-endpoint' => 'https://mirror.example/'));

		self::assertFalse($endpoints->keepsAddress($id));

		$this->expectException(\InvalidArgumentException::class);

		$endpoints->address($id);
	}

	public function testAnAddressIsKeptForTheEndpointsTheGateRequestsByName()
	{
		$endpoints = new Endpoints();

		self::assertSame(
			array('update-check', 'news-feed', 'plugin-feed', 'theme-feed', 'language-pack-list'),
			array_values(array_filter($endpoints->ids(), array($endpoints, 'keepsAddress')))
		);
	}

	/**
	 * @param Endpoints $endpoints
	 * @param string $field
	 * @return array what every row holds under $field, by endpoint id; null where a row has no such field
	 */
	private static function column(Endpoints $endpoints, $field)
	{
		return array_map(function (array $row) use ($field)
		{
			return isset($row[$field]) ? $row[$field] : null;
		}, $endpoints->rows());
	}

	public function testThereIsARowForEveryEndpointInTheOrderOfTheIds()
	{
		$endpoints = new Endpoints();

		self::assertSame($endpoints->ids(), array_keys($endpoints->rows()));
	}

	public function testARowHoldsTheAddressesShownForItsEndpointAndAnOverrideShowsInIt()
	{
		$endpoints = new Endpoints(array('news-feed' => 'https://mirror.example/adminfeed'));

		self::assertSame(array(
			'update-check'           => array('https://e107.org/releases.php'),
			'news-feed'              => array('https://mirror.example/adminfeed'),
			'plugin-feed'            => array('https://e107.org/feed/'),
			'theme-feed'             => array('https://e107.org/feed/'),
			'addon-catalogue'        => array('https://e107.org/service?wsdl', 'https://e107.org/xservice'),
			'addon-download'         => array('https://e107.org/request/'),
			'language-pack-list'     => array('https://e107.org/languagepacks.xml'),
			'language-pack-download' => array('https://github.com/e107translations/'),
			'github-sync'            => array('https://codeload.github.com/e107inc/e107/zip/master'),
		), self::column($endpoints, 'addresses'));
	}

	public function testARowSaysWhetherEveryAddressShownForItIsOnE107Org()
	{
		$onE107Org = array(
			'update-check'           => true,
			'news-feed'              => true,
			'plugin-feed'            => true,
			'theme-feed'             => true,
			'addon-catalogue'        => true,
			'addon-download'         => true,
			'language-pack-list'     => true,
			'language-pack-download' => false,
			'github-sync'            => false,
		);

		self::assertSame($onE107Org, self::column(new Endpoints(), 'e107_org'));

		$moved = new Endpoints(array(
			'news-feed'          => 'https://mirror.example/adminfeed',
			'plugin-feed'        => 'http://E107.org:8080/feed/',
			'theme-feed'         => 'https://e107.org.mirror.example/feed/',
			'language-pack-list' => 'https://mirror.example/e107.org/languagepacks.xml',
			'update-check'       => 'e107.org/releases.php',
		));

		self::assertSame(
			array_merge($onE107Org, array('update-check' => false, 'news-feed' => false, 'theme-feed' => false, 'language-pack-list' => false)),
			self::column($moved, 'e107_org')
		);
	}

	public function testARowNamesTheSamePhrasesWhateverTheLocaleMakesOfCapitals()
	{
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			$labels = self::column(new Endpoints(), 'label');
		}
		finally
		{
			$restore();
		}

		self::assertSame(array(
			'update-check'           => 'LAN_PRIVACY_UPDATE_CHECK_LABEL',
			'news-feed'              => 'LAN_PRIVACY_NEWS_FEED_LABEL',
			'plugin-feed'            => 'LAN_PRIVACY_PLUGIN_FEED_LABEL',
			'theme-feed'             => 'LAN_PRIVACY_THEME_FEED_LABEL',
			'addon-catalogue'        => 'LAN_PRIVACY_ADDON_CATALOGUE_LABEL',
			'addon-download'         => 'LAN_PRIVACY_ADDON_DOWNLOAD_LABEL',
			'language-pack-list'     => 'LAN_PRIVACY_LANGUAGE_PACK_LIST_LABEL',
			'language-pack-download' => 'LAN_PRIVACY_LANGUAGE_PACK_DOWNLOAD_LABEL',
			'github-sync'            => 'LAN_PRIVACY_GITHUB_SYNC_LABEL',
		), $labels);
	}

	public function testOnlyAnEndpointE107ContactsUnpromptedHasASwitch()
	{
		self::assertSame(array(
			'update-check'           => array('pref' => 'check_updates', 'default' => false, 'label' => 'LAN_PRIVACY_UPDATE_CHECK_SWITCH_LABEL', 'purpose' => 'LAN_PRIVACY_UPDATE_CHECK_SWITCH_PURPOSE'),
			'news-feed'              => array('pref' => 'privacy_news_feed', 'default' => true, 'label' => 'LAN_PRIVACY_NEWS_FEED_SWITCH_LABEL', 'purpose' => 'LAN_PRIVACY_NEWS_FEED_SWITCH_PURPOSE'),
			'plugin-feed'            => array('pref' => 'privacy_plugin_feed', 'default' => true, 'label' => 'LAN_PRIVACY_PLUGIN_FEED_SWITCH_LABEL', 'purpose' => 'LAN_PRIVACY_PLUGIN_FEED_SWITCH_PURPOSE'),
			'theme-feed'             => array('pref' => 'privacy_theme_feed', 'default' => true, 'label' => 'LAN_PRIVACY_THEME_FEED_SWITCH_LABEL', 'purpose' => 'LAN_PRIVACY_THEME_FEED_SWITCH_PURPOSE'),
			'addon-catalogue'        => array('pref' => 'privacy_addon_update_check', 'default' => true, 'label' => 'LAN_PRIVACY_ADDON_CATALOGUE_SWITCH_LABEL', 'purpose' => 'LAN_PRIVACY_ADDON_CATALOGUE_SWITCH_PURPOSE'),
			'addon-download'         => null,
			'language-pack-list'     => null,
			'language-pack-download' => null,
			'github-sync'            => null,
		), self::column(new Endpoints(), 'switch'));
	}

	public function testEveryPhraseARowNamesIsInThePrivacyLanguageFile()
	{
		$named = array();

		foreach((new Endpoints())->rows() as $row)
		{
			$named[] = array($row['label'], $row['purpose'], $row['sends'], $row['trigger']);
			$named[] = $row['switch'] ? array($row['switch']['label'], $row['switch']['purpose']) : array();
		}

		$named = call_user_func_array('array_merge', $named);

		self::assertNotEmpty($named);
		self::assertSame(array(), array_values(array_diff($named, array_keys(array_filter(self::englishPhrases('admin/lan_privacy.php'))))));
	}
}
