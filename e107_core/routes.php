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
		\e107\Routing\Route::queryWord('user/passkeys', \e107\User\PasskeySettings::QUERY_WORD, function () use ($parse)
		{
			e107::coreLan('passkey');

			$user = e107::getUser();
			$session = e107::getSession();
			$messages = e107::getMessage();
			$date = e107::getDate();
			$siteUrl = e107::getPref('siteurl');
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
				new \e107\User\PasskeyPages(
					array_replace_recursive(e107::getCoreTemplate('passkey', null, false), e107::getCoreTemplate('passkey', null, true, true)),
					e_HTTP.\e107\User\PasskeySettings::RELATIVE_URL,
					is_string($siteUrl) ? $siteUrl : '',
					$session->getFormToken(),
					$parse,
					function ($time) use ($date) { return $date->convert_date($time, 'short'); },
					function () { e107::js('footer', '{e_WEB}js/core/passkey.js'); }
				),
				e107::getUrl()->create('user/myprofile/edit'),
				e_LOGIN,
				function ($token) use ($session) { return true === $session->checkFormToken($token); },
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
		\e107\Routing\Route::internal('system/error/notfound', $errorPage(404)),
		\e107\Routing\Route::internal('system/error/forbidden', $errorPage(403)),
		\e107\Routing\Route::internal('system/error/servererror', $errorPage(500)),
	);
});
