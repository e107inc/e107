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
use e107\Passkey\Passkey;
use e107\Passkey\Passkeys;
use e107\Passkey\Refusal;
use InvalidArgumentException;

/**
 * A member's passkeys page: lists them, adds one once the current password is confirmed, renames and removes them, and switches whether the account always asks for a passkey.
 *
 * Every POST is refused unless it carries the session's form token, which this class checks itself; adding, removing and the switch also need the current password.
 */
final class PasskeySettings implements RequestHandlerInterface
{
	/** The query-string word of the page, as in index.php?passkeys. */
	const QUERY_WORD = 'passkeys';

	/** The page's address under the site's root, as in index.php?passkeys. */
	const RELATIVE_URL = 'index.php?'.self::QUERY_WORD;

	/** @var Passkeys */
	private $passkeys;

	/** @var int */
	private $userId;

	/** @var string */
	private $loginName;

	/** @var string */
	private $displayName;

	/** @var SignInToken */
	private $signInToken;

	/** @var bool */
	private $isLoggedInAs;

	/** @var array */
	private $post;

	/** @var array */
	private $query;

	/** @var PasskeyPages */
	private $pages;

	/** @var string */
	private $settingsUrl;

	/** @var string */
	private $loginUrl;

	/** @var callable */
	private $isTokenValid;

	/** @var callable */
	private $confirmPassword;

	/** @var callable */
	private $queueMessage;

	/**
	 * @internal {@see e107_core/routes.php} builds it.
	 * @param Passkeys $passkeys asked whether it is switched on before anything else; while it is off it is asked nothing more and the page leads away
	 * @param int $userId the signed-in account, from the session; 0 for a guest
	 * @param string $loginName as stored, entity-encoded
	 * @param string $displayName as stored, entity-encoded
	 * @param SignInToken $signInToken the session's, as {@see \e_session::getSignInToken()} gives it
	 * @param bool $isLoggedInAs whether a main administrator is browsing as the member
	 * @param array $post the posted form
	 * @param array $query the query string's values
	 * @param PasskeyPages $pages
	 * @param string $settingsUrl the member's settings page
	 * @param string $loginUrl the sign-in page
	 * @param callable $isTokenValid given the posted e-token, whether the session issued it
	 * @param callable $confirmPassword given the typed password, whether it is the member's; it counts a wrong one as a failed sign-in
	 * @param callable $queueMessage given 'success' or 'error' and HTML, shows it on the next page drawn
	 */
	public function __construct(
		Passkeys $passkeys,
		$userId,
		$loginName,
		$displayName,
		SignInToken $signInToken,
		$isLoggedInAs,
		array $post,
		array $query,
		PasskeyPages $pages,
		$settingsUrl,
		$loginUrl,
		callable $isTokenValid,
		callable $confirmPassword,
		callable $queueMessage
	)
	{
		if(!is_bool($isLoggedInAs) || !is_int($userId) || $userId < 0)
		{
			throw new InvalidArgumentException('"Logged in as" is a boolean and the account id an integer of 0 or more.');
		}

		foreach(array($loginName, $displayName, $settingsUrl, $loginUrl) as $text)
		{
			if(!is_string($text))
			{
				throw new InvalidArgumentException('Names and addresses are strings.');
			}
		}

		$this->passkeys = $passkeys;
		$this->userId = $userId;
		$this->loginName = $loginName;
		$this->displayName = $displayName;
		$this->signInToken = $signInToken;
		$this->isLoggedInAs = $isLoggedInAs;
		$this->post = $post;
		$this->query = $query;
		$this->pages = $pages;
		$this->settingsUrl = $settingsUrl;
		$this->loginUrl = $loginUrl;
		$this->isTokenValid = $isTokenValid;
		$this->confirmPassword = $confirmPassword;
		$this->queueMessage = $queueMessage;
	}

	/**
	 * @param Request $request
	 * @return Response
	 */
	public function handle(Request $request)
	{
		if(0 === $this->userId)
		{
			return Response::redirect($this->loginUrl);
		}

		if($this->isLoggedInAs)
		{
			return Response::redirect($this->settingsUrl);
		}

		$posted = 'POST' === $request->getMethod();

		if($posted && true !== call_user_func($this->isTokenValid, $this->posted('e-token')))
		{
			return $this->refuse('form_expired');
		}

		if(!$this->passkeys->isSwitchedOn())
		{
			return Response::redirect($this->settingsUrl);
		}

		return $posted ? $this->answerPost() : $this->answerGet();
	}

	/**
	 * @return Response
	 */
	private function answerGet()
	{
		$passkeys = $this->passkeys->getPasskeysOf($this->userId);
		$available = $this->passkeys->isAvailable();
		$atAnotherAddress = !$available && $this->passkeys->isAvailableAtSiteUrl();

		if(!$available && !$atAnotherAddress && array() === $passkeys)
		{
			return Response::redirect($this->settingsUrl);
		}

		if(array_key_exists('rename', $this->query) && $available)
		{
			$passkey = $this->find($passkeys, $this->id($this->query, 'rename'));

			return null === $passkey ? $this->refuse('not_found') : Response::page($this->pages->renaming($passkey));
		}

		if(array_key_exists('remove', $this->query))
		{
			$passkey = $this->find($passkeys, $this->id($this->query, 'remove'));

			return null === $passkey ? $this->refuse('not_found') : Response::page($this->pages->removal($passkey));
		}

		$forThisSite = array();
		$notForThisSite = array();

		foreach($passkeys as $passkey)
		{
			if($this->passkeys->isForThisSite($passkey))
			{
				$forThisSite[] = $passkey;
			}
			elseif($available || $atAnotherAddress)
			{
				$notForThisSite[] = $passkey->getId();
			}
		}

		$alwaysAsks = $this->alwaysAsks();
		$offered = true === $alwaysAsks || (false === $alwaysAsks && $available && array() !== $forThisSite);
		$kept = true === $alwaysAsks && 1 === count($forThisSite) ? $forThisSite[0]->getId() : null;

		return Response::page($this->pages->listing($passkeys, $notForThisSite, $available, $atAnotherAddress, count($passkeys) >= Passkeys::MOST_PER_ACCOUNT, $offered ? $alwaysAsks : null, $kept));
	}

	/**
	 * @return Response
	 */
	private function answerPost()
	{
		switch($this->posted('passkey_action'))
		{
			case 'add':
				return $this->begin();

			case 'create':
				return $this->finish();

			case 'rename':
				return $this->rename();

			case 'remove':
				return $this->remove();

			case 'always_ask':
				return $this->switchAlwaysAsking(true);

			case 'stop_asking':
				return $this->switchAlwaysAsking(false);
		}

		return Response::redirect($this->pages->address());
	}

	/**
	 * @return Response the creation view, which exists only as this answer
	 */
	private function begin()
	{
		$sessionKey = $this->sessionKey();

		if('' === $sessionKey)
		{
			return $this->refuse('not_added');
		}

		if(true !== call_user_func($this->confirmPassword, $this->posted('passkey_password')))
		{
			return $this->refuse('wrong_password');
		}

		try
		{
			$ceremony = $this->passkeys->beginRegistration($this->userId, self::plain($this->loginName), self::plain($this->displayName), $sessionKey, $this->posted('passkey_name'));
		}
		catch(Refusal $refusal)
		{
			return $this->refuse($this->addingRefused($refusal->getReason()));
		}

		return Response::page($this->pages->creation($ceremony));
	}

	/**
	 * @return Response
	 */
	private function finish()
	{
		$sessionKey = $this->sessionKey();

		if('' === $sessionKey)
		{
			return $this->refuse('not_added');
		}

		try
		{
			$passkey = $this->passkeys->finishRegistration($this->posted('passkey_ticket'), $this->posted('passkey_answer'), $this->userId, $sessionKey);
		}
		catch(Refusal $refusal)
		{
			return $this->refuse($refusal->isTicketFault() ? 'too_slow' : $this->addingRefused($refusal->getReason()));
		}

		return $this->succeed('added', $passkey->getName());
	}

	/**
	 * @return Response
	 */
	private function rename()
	{
		$id = $this->id($this->post, 'passkey_id');

		if(!$this->passkeys->isAvailable() || null === $id)
		{
			return $this->refuse('not_renamed');
		}

		try
		{
			$renamed = $this->passkeys->rename($this->userId, $id, $this->posted('passkey_name'));
		}
		catch(Refusal $refusal)
		{
			return $this->refuse('name_refused', array('rename' => $id));
		}

		return $renamed ? $this->succeed('renamed', '') : $this->refuse('not_renamed');
	}

	/**
	 * @return Response
	 */
	private function remove()
	{
		$id = $this->id($this->post, 'passkey_id');

		if(true !== call_user_func($this->confirmPassword, $this->posted('passkey_password')))
		{
			return $this->refuse('wrong_password', null === $id ? array() : array('remove' => $id));
		}

		$passkey = $this->find($this->passkeys->getPasskeysOf($this->userId), $id);

		if(null === $passkey)
		{
			return $this->refuse('not_found');
		}

		try
		{
			$removed = $this->passkeys->remove($this->userId, $passkey->getId());
		}
		catch(Refusal $refusal)
		{
			return $this->refuse('required' === $refusal->getReason() ? 'last_kept' : 'not_removed');
		}

		return $removed ? $this->succeed('removed', $passkey->getName()) : $this->refuse('not_removed');
	}

	/**
	 * @param bool $on
	 * @return Response
	 */
	private function switchAlwaysAsking($on)
	{
		if(true !== call_user_func($this->confirmPassword, $this->posted('passkey_password')))
		{
			return $this->refuse('wrong_password');
		}

		try
		{
			if($on)
			{
				$this->passkeys->requireFor($this->userId);
			}
			else
			{
				$this->passkeys->stopRequiringFor($this->userId);
			}
		}
		catch(Refusal $refusal)
		{
			return $this->refuse('required' === $refusal->getReason() ? 'add_one_first' : 'not_switched');
		}

		return $this->succeed($on ? 'now_asks' : 'no_longer_asks', '');
	}

	/**
	 * @return bool|null whether the account always asks for a passkey; null when that cannot be read
	 */
	private function alwaysAsks()
	{
		try
		{
			return $this->passkeys->isRequiredFor($this->userId);
		}
		catch(Refusal $refusal)
		{
			return null;
		}
	}

	/**
	 * @param string $reason a {@see Refusal} reason from adding
	 * @return string the message for it; a duplicate reads like any other failure, so that it says nothing about whose passkey it is
	 */
	private function addingRefused($reason)
	{
		$messages = array('name' => 'name_refused', 'cap' => 'full');

		return isset($messages[$reason]) ? $messages[$reason] : 'not_added';
	}

	/**
	 * @param string $message
	 * @param string $name
	 * @return Response
	 */
	private function succeed($message, $name)
	{
		call_user_func($this->queueMessage, 'success', $this->pages->message($message, $name));

		return Response::redirect($this->pages->address());
	}

	/**
	 * @param string $message
	 * @param array<string, int> $back the query of the form to return to; the list when empty
	 * @return Response
	 */
	private function refuse($message, array $back = array())
	{
		call_user_func($this->queueMessage, 'error', $this->pages->message($message));

		return Response::redirect($this->pages->address($back));
	}

	/**
	 * @return string SHA-256 over the session's sign-in token as a string; '' when it names another account or no record of this session
	 */
	private function sessionKey()
	{
		if($this->signInToken->accountId() !== $this->userId || '' === $this->signInToken->handle())
		{
			return '';
		}

		return hash('sha256', (string) $this->signInToken);
	}

	/**
	 * @param Passkey[] $passkeys
	 * @param int|null $id
	 * @return Passkey|null
	 */
	private function find(array $passkeys, $id)
	{
		foreach($passkeys as $passkey)
		{
			if($passkey->getId() === $id)
			{
				return $passkey;
			}
		}

		return null;
	}

	/**
	 * @param array $values
	 * @param string $key
	 * @return int|null the positive id it holds, written in decimal
	 */
	private function id(array $values, $key)
	{
		$value = Request::getStringParam($values, $key);

		return 1 === preg_match('/\A[1-9][0-9]{0,8}\z/', $value) ? (int) $value : null;
	}

	/**
	 * @param string $key
	 * @return string
	 */
	private function posted($key)
	{
		return Request::getStringParam($this->post, $key);
	}

	/**
	 * @param string $stored
	 * @return string as the member typed it
	 */
	private static function plain($stored)
	{
		return html_entity_decode($stored, ENT_QUOTES, 'UTF-8');
	}
}
