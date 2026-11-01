<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * The fields the feed import providers render in their setup forms, and what they read back from them.
 */
class rssProvidersTest extends \Codeception\Test\Unit
{
	protected function _before()
	{
		require_once(e_PLUGIN.'import/providers/blogger_import_class.php');
		require_once(e_PLUGIN.'import/providers/livejournal_import_class.php');
		require_once(e_PLUGIN.'import/providers/html_import_class.php');

		$_POST = array();
	}

	protected function _after()
	{
		$_POST = array();
	}

	/**
	 * @return array
	 */
	public function providerProvider()
	{
		return array(
			'blogger'     => array('blogger_import', 'bloggerUrl'),
			'livejournal' => array('livejournal_import', 'siteUrl'),
		);
	}

	/**
	 * @dataProvider providerProvider
	 * @param string $class
	 * @param string $urlField
	 */
	public function testTheProviderOffersTheImageSwitch($class, $urlField)
	{
		$_POST = array('bloggerUrl' => '', 'bloggerCleanup' => '', 'siteUrl' => '');
		$_POST[$urlField] = 'http://blog.example.net';

		$provider = new $class();
		$html = '';

		foreach ($provider->config() as $row)
		{
			$html .= $row['html'];
		}

		self::assertStringContainsString('rss_saveimages', $html,
			'A provider inheriting saveImages() has to render the field that turns it on');
	}

	/**
	 * @dataProvider providerProvider
	 * @param string $class
	 * @param string $urlField
	 */
	public function testTheProviderReadsTheImageSwitch($class, $urlField)
	{
		$_POST = array($urlField => 'http://blog.example.net', 'rss_saveimages' => 1);

		$provider = new $class();
		$provider->init();

		self::assertTrue($provider->importImages,
			'The preference the inherited saveImages() reads has to be set here too');
	}

	/**
	 * @return array
	 */
	public function addressFieldProvider()
	{
		return array(
			'livejournal' => array('livejournal_import', 'bloggerUrl'),
			'html'        => array('html_import', 'rss_feed'),
		);
	}

	/**
	 * @dataProvider addressFieldProvider
	 * @param string $class
	 * @param string $otherField a field of another provider that the address field once echoed
	 */
	public function testTheProviderEchoesItsOwnAddressFieldEscaped($class, $otherField)
	{
		$_POST = array('siteUrl' => "http://x.example.net/'><script>", $otherField => 'not this one');

		$provider = new $class();
		$config = $provider->config();

		self::assertStringNotContainsString('not this one', $config[0]['html'], 'The field named siteUrl has to echo siteUrl');
		self::assertStringNotContainsString('<script>', $config[0]['html']);
		self::assertStringContainsString('x.example.net', $config[0]['html']);
	}
}
