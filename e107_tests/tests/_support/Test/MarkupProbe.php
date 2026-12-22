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
 * Payloads whose handler runs when an image with the address "x" fails, and the wait that gives one its chance.
 *
 * The Cest that uses it defines TIMEOUT, the seconds to wait.
 */
trait MarkupProbe
{
	/**
	 * Waits for an image with the payload's address to fail, so an image the payload built a moment ago has failed too.
	 */
	private function waitForAPayloadToRun(\WebDriverTester $I)
	{
		$I->executeJS('window.__payloadSentinel = false; var img = new Image();'
			.' img.onerror = function () { window.__payloadSentinel = true; }; img.src = "x";');
		$I->waitForJS('return window.__payloadSentinel === true;', self::TIMEOUT);
	}
}
