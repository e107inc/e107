<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * {EMAILTO=address} prints a mail link around the e-mail icon.
 */
class emailtoShortcodeTest extends \Codeception\Test\Unit
{
	/**
	 * @dataProvider addresses
	 * @param string $address as it is stored
	 * @param string $href
	 */
	public function testTheAddressStaysInsideTheLink($address, $href)
	{
		self::assertStringStartsWith("<a href='mailto:" . $href . "'>", e107::getParser()->parseTemplate('{EMAILTO=' . $address . '}', true));
	}

	/**
	 * @return array
	 */
	public function addresses()
	{
		return array(
			'an ordinary address'           => array('jo@example.com', 'jo@example.com'),
			'a quote that is not encoded'   => array("o'neill@example.com", 'o&#039;neill@example.com'),
			'a quote that is encoded'       => array('o&#039;neill@example.com', 'o&#039;neill@example.com'),
		);
	}
}
