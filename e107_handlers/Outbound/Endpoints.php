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
 * The services of the e107 project that a site contacts: the address of each one {@see Gate::request()} carries, and what the site's administrator is told and may switch off about each.
 */
class Endpoints
{
	const UPDATE_CHECK = 'update-check';
	const NEWS_FEED = 'news-feed';
	const PLUGIN_FEED = 'plugin-feed';
	const THEME_FEED = 'theme-feed';
	const ADDON_CATALOGUE = 'addon-catalogue';
	const ADDON_DOWNLOAD = 'addon-download';
	const LANGUAGE_PACK_LIST = 'language-pack-list';
	const LANGUAGE_PACK_DOWNLOAD = 'language-pack-download';
	const GITHUB_SYNC = 'github-sync';

	/** Where the catalogue's SOAP adapter fetches its WSDL; its calls go to the address that WSDL names. */
	const ADDON_CATALOGUE_SOAP_ADDRESS = 'https://e107.org/service?wsdl';

	/** Where the catalogue's adapter for a PHP without SOAP sends its requests. */
	const ADDON_CATALOGUE_XML_ADDRESS = 'https://e107.org/xservice';

	/** Where an add-on download is requested. */
	const ADDON_DOWNLOAD_ADDRESS = 'https://e107.org/request/';

	/** What a language pack's address in the list starts with, followed by <repository>/archive/<tag>.zip or <repository>/archive/refs/tags/<tag>.zip; the download goes to the list's address. */
	const LANGUAGE_PACK_DOWNLOAD_ADDRESS = 'https://github.com/e107translations/';

	/** Where the GitHub sync downloads from. */
	const GITHUB_SYNC_ADDRESS = 'https://codeload.github.com/e107inc/e107/zip/master';

	/** The referrerpolicy of an img whose address an endpoint's answer named. */
	const PICTURE_REFERRER_POLICY = 'no-referrer';

	/** @var string[] address by endpoint id */
	private $addresses;

	/** @var array[] the addresses an administrator is shown for an endpoint whose transport keeps its own, by endpoint id */
	private $described = array(
		self::ADDON_CATALOGUE        => array(self::ADDON_CATALOGUE_SOAP_ADDRESS, self::ADDON_CATALOGUE_XML_ADDRESS),
		self::ADDON_DOWNLOAD         => array(self::ADDON_DOWNLOAD_ADDRESS),
		self::LANGUAGE_PACK_DOWNLOAD => array(self::LANGUAGE_PACK_DOWNLOAD_ADDRESS),
		self::GITHUB_SYNC            => array(self::GITHUB_SYNC_ADDRESS),
	);

	/** @var array[] the core pref that switches off the requests e107 makes to an endpoint unprompted, and how it reads when absent, by endpoint id */
	private $switches = array(
		self::UPDATE_CHECK    => array('pref' => 'check_updates', 'default' => false),
		self::NEWS_FEED       => array('pref' => 'privacy_news_feed', 'default' => true),
		self::PLUGIN_FEED     => array('pref' => 'privacy_plugin_feed', 'default' => true),
		self::THEME_FEED      => array('pref' => 'privacy_theme_feed', 'default' => true),
		self::ADDON_CATALOGUE => array('pref' => 'privacy_addon_update_check', 'default' => true),
	);

	/**
	 * @param string[] $addresses addresses by endpoint id, each replacing the built-in one; an id without a built-in address is ignored
	 */
	public function __construct(array $addresses = array())
	{
		$addonFeed = 'https://e107.org/feed/';

		$builtIn = array(
			self::UPDATE_CHECK       => 'https://e107.org/releases.php',
			self::NEWS_FEED          => 'https://e107.org/adminfeed',
			self::PLUGIN_FEED        => $addonFeed,
			self::THEME_FEED         => $addonFeed,
			self::LANGUAGE_PACK_LIST => 'https://e107.org/languagepacks.xml',
		);

		$this->addresses = array_intersect_key($addresses, $builtIn) + $builtIn;
	}

	/**
	 * @return string[] every endpoint id
	 */
	public function ids()
	{
		return array(
			self::UPDATE_CHECK,
			self::NEWS_FEED,
			self::PLUGIN_FEED,
			self::THEME_FEED,
			self::ADDON_CATALOGUE,
			self::ADDON_DOWNLOAD,
			self::LANGUAGE_PACK_LIST,
			self::LANGUAGE_PACK_DOWNLOAD,
			self::GITHUB_SYNC,
		);
	}

	/**
	 * @param string $id
	 * @return bool whether an address is kept for $id; false for an endpoint whose transport keeps its own, and for anything that is not an endpoint
	 */
	public function keepsAddress($id)
	{
		return is_string($id) && isset($this->addresses[$id]);
	}

	/**
	 * @param string $id
	 * @param array $query appended after a question mark, whatever the address already holds
	 * @return string
	 * @throws \InvalidArgumentException when $id is not an endpoint, or is one whose transport keeps its own address
	 */
	public function address($id, array $query = array())
	{
		if(!$this->keepsAddress($id))
		{
			throw new \InvalidArgumentException('No outbound address is kept for '.var_export($id, true));
		}

		$queryString = http_build_query($query, '', '&');

		return $this->addresses[$id].(($queryString === '') ? '' : '?'.$queryString);
	}

	/**
	 * What an administrator is told about each endpoint, and the switch {@see Gate::permitsUnprompted()} reads for it.
	 *
	 * @return array[] by endpoint id, in the order of {@see Endpoints::ids()}, each row holding:
	 *   'addresses' string[] the addresses an administrator is shown for it: the one kept for it, or for an endpoint whose transport keeps its own, that endpoint's _ADDRESS constants, each of which says how far a request follows it
	 *   'e107_org' bool whether every one of those addresses is on the host e107.org
	 *   'switch' array|null for an endpoint e107 contacts unprompted, 'pref' (the core pref that switches that off), 'default' (bool, how the pref reads when absent) and 'label' and 'purpose' (the names of the language keys for what the switch is called and what it switches off); null for one only an administrator's own action contacts
	 *   'label', 'purpose', 'sends', 'trigger' string the names of the language keys for what it is called, why e107 contacts it, what a request sends and what sets one off: LAN_PRIVACY_ then the id in capitals with each hyphen an underscore, then _LABEL and so on
	 */
	public function rows()
	{
		$rows = array();

		foreach($this->ids() as $id)
		{
			$key = 'LAN_PRIVACY_'.\eShims::strtoupper(str_replace('-', '_', $id));

			$addresses = $this->keepsAddress($id) ? array($this->addresses[$id]) : $this->described[$id];

			$rows[$id] = array(
				'addresses' => $addresses,
				'e107_org'  => $this->areOnE107Org($addresses),
				'switch'    => isset($this->switches[$id]) ? $this->switches[$id] + array('label' => $key.'_SWITCH_LABEL', 'purpose' => $key.'_SWITCH_PURPOSE') : null,
				'label'     => $key.'_LABEL',
				'purpose'   => $key.'_PURPOSE',
				'sends'     => $key.'_SENDS',
				'trigger'   => $key.'_TRIGGER',
			);
		}

		return $rows;
	}

	/**
	 * @param string[] $addresses
	 * @return bool
	 */
	private function areOnE107Org(array $addresses)
	{
		foreach($addresses as $address)
		{
			if(strcasecmp((string) parse_url($address, PHP_URL_HOST), 'e107.org') !== 0)
			{
				return false;
			}
		}

		return true;
	}
}
