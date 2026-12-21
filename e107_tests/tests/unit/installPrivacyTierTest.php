<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

use e107\Outbound\Tier;
use e107\Reflection\ReflectionMethod;

/**
 * The privacy tiers install.php's Website Preferences step offers, drawn by its own method on the installer's class lifted out of the script: one radio button for each tier the Privacy page offers, under that page's name for it and a sentence of the installer's own.
 */
class installPrivacyTierTest extends \Test\Unit
{
	const INSTALLER = 'e_install_offering_privacy_tiers';

	/**
	 * @beforeClass
	 */
	public static function loadTheInstallerAndItsPhrases()
	{
		if(!class_exists(self::INSTALLER, false))
		{
			$class = \Test\Tokens::classSource(file_get_contents(APP_PATH.'/install.php'), 'e_install');
			self::assertNotNull($class, 'install.php no longer declares e_install.');

			eval('use e107\Outbound\Tier; '.preg_replace('/\bclass\s+e_install\b/', 'class '.self::INSTALLER, $class, 1));
		}

		e107::includeLan(e_LANGUAGEDIR.'English/lan_installer.php');
		e107::coreLan('privacy', true);
	}

	/**
	 * @param array $prefs the answers the install holds so far
	 * @return \DOMXPath over what the step shows for the privacy tier
	 */
	private static function options(array $prefs = array())
	{
		$class = new \ReflectionClass(self::INSTALLER);
		$installer = $class->newInstanceWithoutConstructor();
		$installer->previous_steps = array('prefs' => $prefs);

		$draw = new ReflectionMethod(self::INSTALLER, 'privacyTierOptions');

		return self::pageXPath($draw->invoke($installer));
	}

	/**
	 * @param \DOMXPath $options
	 * @return array the name each radio button's label gives its tier and the sentence under the name, by the value the button posts
	 */
	private static function wording(\DOMXPath $options)
	{
		$wording = array();

		foreach($options->query("//div[@class='radio']/label[input[@type='radio'][@name='privacy_tier']]") as $label)
		{
			$value = $options->query('input', $label)->item(0)->getAttribute('value');

			$wording[$value] = array(
				$options->query('strong', $label)->item(0)->textContent,
				$options->query('br/following-sibling::text()', $label)->item(0)->textContent,
			);
		}

		return $wording;
	}

	/**
	 * @param \DOMXPath $options
	 * @return string[] the values of the radio buttons that are checked
	 */
	private static function checked(\DOMXPath $options)
	{
		$checked = array();

		foreach($options->query("//input[@name='privacy_tier'][@checked]") as $input)
		{
			$checked[] = $input->getAttribute('value');
		}

		return $checked;
	}

	/**
	 * @return array what the step has to write for each tier, in the order it shows them
	 */
	private static function expectedWording()
	{
		$names = self::englishPhrases('admin/lan_privacy.php');
		$sentences = self::englishPhrases('lan_installer.php');

		return array(
			'functional' => array($names['LAN_PRIVACY_TIER_FUNCTIONAL'], $sentences['LANINS_PRIVACY_TIER_FUNCTIONAL_HELP']),
			'dark'       => array($names['LAN_PRIVACY_TIER_DARK'], $sentences['LANINS_PRIVACY_TIER_DARK_HELP']),
			'survey'     => array($names['LAN_PRIVACY_TIER_SURVEY'], $sentences['LANINS_PRIVACY_TIER_SURVEY_HELP']),
		);
	}

	public function testTheStepOffersEveryTierThePrivacyPageOffersUnderThatPagesNameWithASentenceOfItsOwn()
	{
		$options = self::options();
		$wording = self::wording($options);

		self::assertSame(explode(',', Tier::OFFERED), array_keys($wording), 'the installer and the Privacy page have to offer the same tiers in the same order');
		self::assertSame(self::expectedWording(), $wording);
		self::assertSame(array('functional'), self::checked($options), 'before any choice the step has to check Functional and nothing else');
	}

	public function testTheStepChecksTheTierChosenEarlierInTheInstall()
	{
		self::assertSame(array('dark'), self::checked(self::options(array('privacy_tier' => 'dark'))));
		self::assertSame(array('survey'), self::checked(self::options(array('privacy_tier' => 'survey'))));
	}

	public function testTheStepNamesItsTiersWhateverTheLocaleMakesOfCapitals()
	{
		$restore = $this->withLocale(LC_CTYPE, self::TURKISH_LOCALE);

		try
		{
			self::assertSame(self::expectedWording(), self::wording(self::options()));
		}
		finally
		{
			$restore();
		}
	}
}
