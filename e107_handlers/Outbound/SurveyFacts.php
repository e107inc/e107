<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Outbound;

/**
 * The five facts about a site that its core update check also sends while its privacy tier is Survey.
 */
class SurveyFacts
{
	/** @var \e_pref */
	private $config;

	/** @var string */
	private $phpVersion;

	/**
	 * @param \e_pref $config read at every {@see SurveyFacts::all()}, never before
	 * @param string $phpVersion the running PHP's version, as PHP_VERSION gives it
	 */
	public function __construct(\e_pref $config, $phpVersion)
	{
		$this->config = $config;
		$this->phpVersion = (string) $phpVersion;
	}

	/**
	 * @return string[] the facts as the site stands now, by the name of the query parameter each travels under, in the order they are sent; one the site does not hold is ''
	 */
	public function all()
	{
		$installed = $this->config->get('plug_installed');

		return array(
			'version'     => $this->stored('version'),
			'php_version' => preg_match('/^\d+\.\d+\.\d+/', $this->phpVersion, $release) ? $release[0] : '',
			'theme'       => $this->stored('sitetheme'),
			'plugins'     => (string) (is_array($installed) ? count($installed) : 0),
			'language'    => $this->stored('sitelanguage'),
		);
	}

	/**
	 * @param string $pref
	 * @return string the pref's value, '' when it is absent or not a string
	 */
	private function stored($pref)
	{
		$value = $this->config->get($pref);

		return is_string($value) ? $value : '';
	}
}
