<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Core routes in the order they are tried, each with the factory that composes its handler.
 *
 */

if (!defined('e107_INIT')) { exit; }

return call_user_func(function ()
{
	$errorBody = function ($statusCode) { return e107::getError()->render($statusCode); };
	$parse = function ($markup, array $vars) { return e107::getParser()->parseTemplate($markup, true, null, new e_vars($vars)); };
	$errorPage = function ($statusCode) use ($errorBody)
	{
		return function () use ($statusCode, $errorBody) { return new \e107\System\ErrorPage($statusCode, LAN_ERROR, $errorBody); };
	};
	$passkeyPages = function ($pageUrl) use ($parse)
	{
		$date = e107::getDate();
		$siteUrl = e107::getPref('siteurl');

		return new \e107\User\PasskeyPages(
			array_replace_recursive(e107::getCoreTemplate('passkey', null, false), e107::getCoreTemplate('passkey', null, true, true)),
			$pageUrl,
			is_string($siteUrl) ? $siteUrl : '',
			e107::getSession()->getFormToken(),
			$parse,
			function ($time) use ($date) { return $date->convert_date($time, 'short'); },
			function () { e107::js('footer', '{e_WEB}js/core/passkey.js'); }
		);
	};
	$isFormTokenValid = function ($token) { return true === e107::getSession()->checkFormToken($token); };

	return array(
		\e107\Routing\Route::queryWord('user/logout', \e107\User\LogoutConfirmation::QUERY_WORD, function () use ($parse)
		{
			$redirect = e107::getRedirect();

			return new \e107\User\LogoutConfirmation(
				e107::getUser()->isUser(),
				e107::getCoreTemplate('logout', 'confirm', true, true),
				e_HTTP.'index.php',
				e107::getSession()->getFormToken(),
				SITEURL,
				function ($url) use ($redirect) { return !$redirect->leavesThisSite($url); },
				$parse
			);
		}),
		\e107\Routing\Route::queryWord('user/passkeys', \e107\User\PasskeySettings::QUERY_WORD, function () use ($passkeyPages, $isFormTokenValid)
		{
			e107::coreLan('passkey');

			$user = e107::getUser();
			$session = e107::getSession();
			$messages = e107::getMessage();
			$loginName = (string) $user->getValue('loginname');

			return new \e107\User\PasskeySettings(
				e107::getPasskeys(),
				$user->isUser() ? (int) $user->getId() : 0,
				$loginName,
				(string) $user->getName(),
				$session->getSignInToken(),
				(bool) $user->getParentId(),
				$_POST,
				$_GET,
				$passkeyPages(e_HTTP.\e107\User\PasskeySettings::RELATIVE_URL),
				e107::getUrl()->create('user/myprofile/edit'),
				e_LOGIN,
				$isFormTokenValid,
				function ($password) use ($user, $loginName)
				{
					if(false !== e107::getUserSession()->CheckPassword($password, $loginName, (string) $user->getValue('password')))
					{
						return true;
					}

					require_once(e_HANDLER.'login.php');

					return (new userlogin())->noteFailedPassword($loginName);
				},
				function ($type, $html) use ($messages) { $messages->add($html, $type, true); }
			);
		}),
		\e107\Routing\Route::queryWord('user/passkey', \e107\User\PasskeySignIn::QUERY_WORD, function () use ($passkeyPages, $isFormTokenValid)
		{
			e107::coreLan('passkey');

			$user = e107::getUser();
			$messages = e107::getMessage();

			return new \e107\User\PasskeySignIn(
				e107::getPasskeys(),
				$user->isUser(),
				$_POST,
				$passkeyPages(e_HTTP.\e107\User\PasskeySignIn::RELATIVE_URL),
				e_LOGIN,
				$isFormTokenValid,
				function ($answer, $ticket) use ($user) { return $user->loginPasskey($answer, $ticket, false); },
				function ($type, $html) use ($messages) { $messages->add($html, $type); },
				function () use ($messages) { return $messages->setUnique()->render(); }
			);
		}),
		\e107\Routing\Route::internal('system/error/notfound', $errorPage(404)),
		\e107\Routing\Route::internal('system/error/forbidden', $errorPage(403)),
		\e107\Routing\Route::internal('system/error/servererror', $errorPage(500)),
	);
});
