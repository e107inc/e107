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
 * The five facts a Survey site's update check also sends: their names, their order, the form each value takes, and that they are those of the site as it stands when they are asked for.
 */
class SurveyFactsTest extends \Test\Unit
{
	/** @var \e_pref */
	private $config;

	protected function _before()
	{
		$this->config = new \e_pref('e107_tests_survey_facts');
	}

	/**
	 * @param array $prefs
	 * @param string $phpVersion
	 * @return string[]
	 */
	private function factsOf(array $prefs, $phpVersion = '8.3.6')
	{
		foreach($prefs as $name => $value)
		{
			$this->config->set($name, $value);
		}

		$facts = new SurveyFacts($this->config, $phpVersion);

		return $facts->all();
	}

	public function testTheFactsAreTheFiveUnderTheirNamesInTheOrderTheyAreSent()
	{
		$facts = $this->factsOf(array(
			'version'        => '2.4.0',
			'sitetheme'      => 'bootstrap5',
			'plug_installed' => array('news' => '1.0', 'forum' => '2.1', 'p7rp' => '0.1'),
			'sitelanguage'   => 'English',
			'siteurl'        => 'https://example.test/',
			'sitename'       => 'p7rp',
			'siteadminemail' => 'p7rp@example.test',
		));

		self::assertSame(array(
			'version'     => '2.4.0',
			'php_version' => '8.3.6',
			'theme'       => 'bootstrap5',
			'plugins'     => '3',
			'language'    => 'English',
		), $facts);
	}

	/**
	 * @return array[] the version pref, then the version sent
	 */
	public function versions()
	{
		return array(
			'a release'     => array('2.4.0', '2.4.0'),
			'a checkout'    => array('2.4.0 (git)', '2.4.0 (git)'),
			'a pre-release' => array('2.4.0-beta1', '2.4.0-beta1'),
			'absent'        => array(null, ''),
			'a number'      => array(2.4, ''),
			'a list'        => array(array('2.4.0'), ''),
		);
	}

	/**
	 * @dataProvider versions
	 * @param mixed $stored
	 * @param string $sent
	 */
	public function testTheVersionIsSentExactlyAsItIsStored($stored, $sent)
	{
		self::assertSame($sent, $this->factsOf(array('version' => $stored))['version']);
	}

	/**
	 * @return array[] what PHP calls its version, then the version sent
	 */
	public function phpVersions()
	{
		return array(
			'a release'               => array('8.3.6', '8.3.6'),
			'a distribution build'    => array('8.3.6-1ubuntu1', '8.3.6'),
			'another distribution'    => array('7.4.33-1+deb11u5', '7.4.33'),
			'a release candidate'     => array('8.6.0RC1', '8.6.0'),
			'a development build'     => array('8.6.0-dev', '8.6.0'),
			'two digits in each part' => array('10.12.14', '10.12.14'),
			'no patch number'         => array('8.3', ''),
			'something before it'     => array('PHP 8.3.6', ''),
			'nothing'                 => array('', ''),
		);
	}

	/**
	 * @dataProvider phpVersions
	 * @param string $reported
	 * @param string $sent
	 */
	public function testThePhpVersionIsItsLeadingThreeNumbersAndNothingElse($reported, $sent)
	{
		self::assertSame($sent, $this->factsOf(array(), $reported)['php_version']);
	}

	/**
	 * @return array[] the plug_installed pref, then the count sent
	 */
	public function installedPlugins()
	{
		return array(
			'two'           => array(array('news' => '1.0', 'forum' => '2.1'), '2'),
			'none'          => array(array(), '0'),
			'absent'        => array(null, '0'),
			'an empty text' => array('', '0'),
			'a text'        => array('news,forum', '0'),
			'a flag'        => array(true, '0'),
		);
	}

	/**
	 * @dataProvider installedPlugins
	 * @param mixed $stored
	 * @param string $sent
	 */
	public function testThePluginsAreCountedAndNeverNamed($stored, $sent)
	{
		$facts = $this->factsOf(array('plug_installed' => $stored));

		self::assertSame($sent, $facts['plugins']);
		self::assertStringNotContainsString('news', implode(' ', $facts));
	}

	public function testASiteThatStoresNoneOfThemSendsEmptyTextsAndNoPlugins()
	{
		self::assertSame(array(
			'version'     => '',
			'php_version' => '',
			'theme'       => '',
			'plugins'     => '0',
			'language'    => '',
		), $this->factsOf(array(), ''));
	}

	public function testAThemeOrLanguageThatIsNotATextIsSentEmpty()
	{
		$facts = $this->factsOf(array('sitetheme' => array('bootstrap5'), 'sitelanguage' => 7));

		self::assertSame('', $facts['theme']);
		self::assertSame('', $facts['language']);
	}

	public function testThePrefsAreReadWhenTheFactsAreAskedForAndNotBefore()
	{
		$facts = new SurveyFacts($this->config, '8.3.6');

		$this->config->set('sitetheme', 'bootstrap5');
		$this->config->set('plug_installed', array('news' => '1.0'));
		$first = $facts->all();

		$this->config->set('sitetheme', 'voux');
		$this->config->set('plug_installed', array('news' => '1.0', 'forum' => '2.1'));
		$second = $facts->all();

		self::assertSame(array('bootstrap5', '1'), array($first['theme'], $first['plugins']));
		self::assertSame(array('voux', '2'), array($second['theme'], $second['plugins']));
	}
}
