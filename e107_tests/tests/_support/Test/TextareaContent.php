<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Holds a text area's markup to ending only at its own end tag.
 */
trait TextareaContent
{
	/**
	 * @param string $html markup holding one text area
	 * @param string|null $kept text the markup must still hold as written, or null to check the end tag alone
	 * @return void
	 */
	protected static function assertTheBoxEndsOnce($html, $kept = null)
	{
		self::assertSame(1, preg_match_all('#</textarea#i', $html), 'the content ended the box');

		if($kept !== null)
		{
			self::assertStringContainsString($kept, $html);
		}
	}
}
