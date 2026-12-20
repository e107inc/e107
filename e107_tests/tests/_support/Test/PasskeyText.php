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
 * The member's Passkeys page and the sign-in's refusal, as the passkey Cests of both suites expect them.
 */
final class PasskeyText
{
	/** The member's Passkeys page, below the site's address. */
	const PASSKEYS_PAGE = '/index.php?passkeys';

	/** What a sign-in with a passkey the site refused says. */
	const REFUSED = 'You could not be signed in with that passkey.';
}
