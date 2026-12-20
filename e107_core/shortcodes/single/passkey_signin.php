<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

/**
 * {PASSKEY_SIGNIN}: a link to the passkey sign-in page, for a visitor who is not signed in, while the site is open and can use passkeys; nothing otherwise.
 *
 * At an address other than the Site URL, the link leads to the sign-in page at the Site URL.
 *
 * @param array|string $parm {PASSKEY_SIGNIN: class=...} adds those classes to the link
 * @return string
 */
function passkey_signin_shortcode($parm = '')
{
	if(e107::getUser()->isUser() || e107::getPref('maintainance_flag'))
	{
		return '';
	}

	$passkeys = e107::getPasskeys();

	if(!$passkeys->isAvailableAtSiteUrl())
	{
		return '';
	}

	$siteUrl = e107::getPref('siteurl');
	$href = $passkeys->isAvailable()
		? e_HTTP.\e107\User\PasskeySignIn::RELATIVE_URL
		: \e107\User\PasskeyPages::addressAtSiteUrl(is_string($siteUrl) ? $siteUrl : '', \e107\User\PasskeySignIn::RELATIVE_URL);

	e107::coreLan('passkey');
	$class = is_array($parm) && isset($parm['class']) && is_string($parm['class']) ? ' '.$parm['class'] : '';

	return '<a'.e107::getParser()->toAttributes(array('class' => 'passkey-signin'.$class, 'href' => $href), true).'>'.LAN_PASSKEY_SIGN_IN.'</a>';
}
