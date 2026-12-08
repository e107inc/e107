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
 * The services of the e107 project that a site contacts, and the address of each one {@see Gate::request()} carries.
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

	/** @var string[] address by endpoint id */
	private $addresses;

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
}
