<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace e107\Passkey;

use e107\Database\ConnectionInterface;
use e107\User\AccountSessions;
use e107\User\SignInToken;
use InvalidArgumentException;

/**
 * Tells a member by mail that a passkey was added to or removed from their account, or that it was set to always ask for a passkey or to stop; on a removal or on that setting being switched on, ends the account's other sessions.
 *
 * @internal {@see \e107::getPasskeys()} hands it to {@see Passkeys} as the announcement.
 */
final class Announcer
{
	const PHRASES = array('added_subject', 'added_body', 'removed_subject', 'removed_body', 'not_you', 'removed_by_admin_subject', 'removed_by_admin_body', 'removed_by_admin_closing', 'required_subject', 'required_body', 'required_closing', 'not_required_subject', 'not_required_body');

	/** @var array[] for each event, whether it names a passkey, whether it ends the account's other sessions, and its closing line's phrase */
	private static $events = array(
		'added'            => array(true, false, 'not_you'),
		'removed'          => array(true, true, 'not_you'),
		'removed_by_admin' => array(false, true, 'removed_by_admin_closing'),
		'required'         => array(false, true, 'required_closing'),
		'not_required'     => array(false, false, 'not_you'),
	);

	/** @var ConnectionInterface */
	private $db;

	/** @var callable */
	private $send;

	/** @var AccountSessions */
	private $sessions;

	/** @var SignInToken */
	private $current;

	/** @var string[] */
	private $phrases;

	/** @var string */
	private $siteName;

	/** @var callable */
	private $now;

	/** @var callable */
	private $report;

	/**
	 * @param ConnectionInterface $db
	 * @param callable $send given the address, the recipient's name and an {@see \e107Email::sendEmail()} array; returns true once sent
	 * @param AccountSessions $sessions
	 * @param SignInToken $current what the request's own session holds, empty for none
	 * @param string[] $phrases each of {@see Announcer::PHRASES}; in added_body and removed_body [x] is the passkey's name; in every body [y] is the site name and [z] the time
	 * @param string $siteName plain text
	 * @param callable $now returns the current date and time as plain text
	 * @param callable $report given the account id and 'sessions' or 'mail', the part of an announcement that failed
	 */
	public function __construct(ConnectionInterface $db, callable $send, AccountSessions $sessions, SignInToken $current, array $phrases, $siteName, callable $now, callable $report)
	{
		foreach(self::PHRASES as $key)
		{
			if(!isset($phrases[$key]) || !is_string($phrases[$key]))
			{
				throw new InvalidArgumentException('Every phrase an announcement uses is given as a string.');
			}
		}

		if(!is_string($siteName))
		{
			throw new InvalidArgumentException('A site name is a string.');
		}

		$this->db = $db;
		$this->send = $send;
		$this->sessions = $sessions;
		$this->current = $current;
		$this->phrases = $phrases;
		$this->siteName = $siteName;
		$this->now = $now;
		$this->report = $report;
	}

	/**
	 * Keeps the request's own session when it is the account's; ends them all when it is anyone else's.
	 * A part that fails is reported, and what it threw is passed on once the mail has been tried.
	 *
	 * @param string $event 'added' or 'removed' by the member, 'removed_by_admin', or 'required' or 'not_required' as the member switches always asking for a passkey on or off
	 * @param int $accountId
	 * @param Passkey|null $passkey the one added or removed; null, and only null, for the other events
	 * @return void
	 */
	public function __invoke($event, $accountId, $passkey = null)
	{
		if(!is_string($event) || !isset(self::$events[$event]) || !is_int($accountId) || (self::$events[$event][0] ? !$passkey instanceof Passkey : null !== $passkey))
		{
			throw new InvalidArgumentException('An announcement is of an event it knows, for an account id, with the passkey when the event names one.');
		}

		list($named, $endsSessions, $closing) = self::$events[$event];

		try
		{
			if($endsSessions)
			{
				$this->endOtherSessions($accountId);
			}
		}
		finally
		{
			$this->mail($event, $accountId, $named ? $passkey->getName() : '', $closing);
		}
	}

	/**
	 * @param int $accountId
	 * @return void
	 */
	private function endOtherSessions($accountId)
	{
		$kept = $this->current->accountId() === $accountId ? $this->current->handle() : '';

		$this->reporting($accountId, 'sessions', function () use ($accountId, $kept)
		{
			$this->sessions->endOthers($accountId, $kept);
		});

		foreach($this->sessions->sessionsOf($accountId) as $session)
		{
			if($session->handle() !== $kept)
			{
				call_user_func($this->report, $accountId, 'sessions');

				return;
			}
		}
	}

	/**
	 * @param string $event what the subject and body keys start with
	 * @param int $accountId
	 * @param string $name the body's [x]
	 * @param string $closing the closing line's key
	 * @return void
	 */
	private function mail($event, $accountId, $name, $closing)
	{
		$read = $this->db->createQueryBuilder()
			->select('user_email', 'user_name')
			->from('user')
			->where('user_id', $accountId);

		if(false === $read->execute())
		{
			call_user_func($this->report, $accountId, 'mail');

			return;
		}

		$account = $this->db->fetch();

		if(empty($account['user_email']))
		{
			return;
		}

		$body = strtr($this->phrases[$event.'_body'], array(
			'[x]' => self::escape($name),
			'[y]' => self::escape($this->siteName),
			'[z]' => self::escape((string) call_user_func($this->now)),
		));

		$mail = array(
			'subject'  => $this->phrases[$event.'_subject'],
			'html'     => true,
			'priority' => 1,
			'template' => 'default',
			'body'     => '<p>'.$body.'</p><p>'.$this->phrases[$closing].'</p>',
		);

		if(true !== $this->reporting($accountId, 'mail', function () use ($account, $mail)
		{
			return call_user_func($this->send, $account['user_email'], $account['user_name'], $mail);
		}))
		{
			call_user_func($this->report, $accountId, 'mail');
		}
	}

	/**
	 * Reports the part as failed when the call throws, and passes on what it threw.
	 *
	 * @param int $accountId
	 * @param string $part 'sessions' or 'mail'
	 * @param callable $call
	 * @return mixed what the call returned
	 */
	private function reporting($accountId, $part, callable $call)
	{
		try
		{
			return $call();
		}
		catch(\Exception $e)
		{
			call_user_func($this->report, $accountId, $part);

			throw $e;
		}
		catch(\Throwable $e)
		{
			call_user_func($this->report, $accountId, $part);

			throw $e;
		}
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function escape($text)
	{
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}
