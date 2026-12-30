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
 * The passkey pages and what they and a sign-in say, as the passkey tests of every suite expect them.
 */
final class PasskeyText
{
	/** The member's Passkeys page, below the site's address. */
	const PASSKEYS_PAGE = '/index.php?passkeys';

	/** The page that asks for a passkey to sign in, below the site's address. */
	const SIGN_IN_PAGE = '/index.php?passkey';

	/** What a sign-in with a passkey the site refused says. */
	const REFUSED = 'You could not be signed in with that passkey.';

	/** What a sign-in by any other way says for an account that always asks for a passkey. */
	const ALWAYS_ASKS = 'This account always asks for a passkey.';

	/** What is said where no address of the site can use passkeys. */
	const UNAVAILABLE = 'This site cannot use passkeys at the moment.';
}
