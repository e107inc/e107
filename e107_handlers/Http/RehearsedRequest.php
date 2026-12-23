<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Http;

/**
 * The current request, for {@see \eRouter::route()} to route ahead of index.php: it keeps the query a script would get and defines neither e_QUERY nor e_PAGE.
 */
final class RehearsedRequest extends \eRequest
{
	/** @var string */
	private $query = '';

	/**
	 * @param string|null $qstring
	 * @return RehearsedRequest
	 */
	public function setLegacyQstring($qstring = null)
	{
		$this->query = (string) $qstring;

		return $this;
	}

	/**
	 * @param string|null $page
	 * @return RehearsedRequest
	 */
	public function setLegacyPage($page = null)
	{
		return $this;
	}

	/**
	 * @return string what the script would read as e_QUERY, '' when the address sets none
	 */
	public function getLegacyQuery()
	{
		return $this->query;
	}
}
