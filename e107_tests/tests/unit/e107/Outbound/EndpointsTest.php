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
 * The catalogue's ids, and the addresses it hands the gate: the ones e107 requested before there was a gate.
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
}
