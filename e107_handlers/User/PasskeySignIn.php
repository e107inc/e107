<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\User;

use e107\Http\Request;
use e107\Http\RequestHandlerInterface;
use e107\Http\Response;
use e107\Passkey\Passkeys;
use e107\Passkey\Refusal;
use InvalidArgumentException;

/**
 * The page where a visitor signs in with a passkey: it asks the browser for one and sends the answer to the sign-in.
 */
final class PasskeySignIn implements RequestHandlerInterface
{
	/** The query-string word of the page, as in index.php?passkey. */
	const QUERY_WORD = 'passkey';

	/** The page's address under the site's root, as in index.php?passkey. */
	const RELATIVE_URL = 'index.php?'.self::QUERY_WORD;

	/** The admin login's passkey step under the admin directory, as in e107_admin/admin.php?passkey. */
	const ADMIN_RELATIVE_URL = 'admin.php?'.self::QUERY_WORD;

	/** @var Passkeys */
	private $passkeys;

	/** @var bool */
	private $isSignedIn;

	/** @var array */
	private $post;

	/** @var PasskeyPages */
	private $pages;

	/** @var string */
	private $loginUrl;

	/** @var callable */
	private $isTokenValid;

	/** @var callable */
	private $signIn;

	/** @var callable */
	private $showMessage;

	/** @var callable */
	private $renderMessages;

	/**
	 * @internal {@see e107_core/routes.php} and {@see e107_admin/auth.php} build it.
	 * @param Passkeys $passkeys asked whether passkeys can be used here before anything else; while they cannot, the page leads to $loginUrl
	 * @param bool $isSignedIn whether the visitor is signed in already; one who is goes on to $loginUrl, which sends a signed-in visitor where a sign-in lands
	 * @param array $post the posted form
	 * @param PasskeyPages $pages
	 * @param string $loginUrl the sign-in page with a password
	 * @param callable $isTokenValid given the posted e-token, whether the session issued it
	 * @param callable $signIn given the browser's answer and the ticket, signs the account in and sends the visitor on; returns false, with the reason queued for the page, when it did not
	 * @param callable $showMessage given 'error' and HTML, shows it on the page this request draws
	 * @param callable $renderMessages returns the HTML of the messages queued for this request, which the page draws itself
	 */
	public function __construct(
		Passkeys $passkeys,
		$isSignedIn,
		array $post,
		PasskeyPages $pages,
		$loginUrl,
		callable $isTokenValid,
		callable $signIn,
		callable $showMessage,
		callable $renderMessages
	)
	{
		if(!is_bool($isSignedIn) || !is_string($loginUrl))
		{
			throw new InvalidArgumentException('"Signed in" is a boolean and the login page\'s address a string.');
		}

		$this->passkeys = $passkeys;
		$this->isSignedIn = $isSignedIn;
		$this->post = $post;
		$this->pages = $pages;
		$this->loginUrl = $loginUrl;
		$this->isTokenValid = $isTokenValid;
		$this->signIn = $signIn;
		$this->showMessage = $showMessage;
		$this->renderMessages = $renderMessages;
	}

	/**
	 * @param Request $request
	 * @return Response
	 */
	public function handle(Request $request)
	{
		if($this->isSignedIn || !$this->passkeys->isAvailable())
		{
			return Response::redirect($this->loginUrl);
		}

		if('POST' === $request->getMethod())
		{
			if(true !== call_user_func($this->isTokenValid, $this->posted('e-token')))
			{
				call_user_func($this->showMessage, 'error', $this->pages->message('form_expired'));
			}
			elseif(true === call_user_func($this->signIn, $this->posted('passkey_answer'), $this->posted('passkey_ticket')))
			{
				return Response::redirect($this->pages->address());
			}
		}

		try
		{
			$ceremony = $this->passkeys->beginSignIn();
		}
		catch(Refusal $refusal)
		{
			return Response::redirect($this->loginUrl);
		}

		return Response::page($this->pages->signingIn($ceremony, $this->loginUrl, 'POST' !== $request->getMethod(), $this->renderMessages));
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function posted($key)
	{
		return Request::getStringParam($this->post, $key);
	}
}
