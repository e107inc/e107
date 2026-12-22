<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Covers {@see e107::encodeNextprevUrl()}, which readies an address for the url field of {NEXTPREV}'s comma form.
 */
class e107NextprevUrlTest extends \Codeception\Test\Unit
{
	/**
	 * @dataProvider addresses
	 * @param string $url
	 * @param string $encoded
	 */
	public function testAnAddressKeepsToTheUrlField($url, $encoded)
	{
		self::assertSame($encoded, e107::encodeNextprevUrl($url));
	}

	/**
	 * @return array[]
	 */
	public function addresses()
	{
		return array(
			'an ordinary address' => array('http://localhost/top.php', 'http://localhost/top.php'),
			'commas, which separate the fields' => array('/talk,relabelled,relabelled', '/talk%2Crelabelled%2Crelabelled'),
			'an equals sign, which starts the keyed form' => array('/total=40', '/total%3D40'),
			'brackets and quotes' => array("/x}{y<z>'\"", '/x%7D%7By%3Cz%3E%27%22'),
			'an address already encoded' => array('/talk%2Cx%3Dy%7B', '/talk%2Cx%3Dy%7B'),
		);
	}
}
