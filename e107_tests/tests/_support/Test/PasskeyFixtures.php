<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

use e107\Passkey\Ceremony;
use e107\Passkey\Passkey;
use e107\Passkey\Passkeys;
use e107\Security\Base64Url;
use e107\Security\Random;
use e107\User\AccountSession;
use e107\WebAuthn\RelyingParty;
use InvalidArgumentException;

/**
 * What the passkey tests share: the passkey table, passkeys planted in it and the markers of spent tickets, all taken away again; passkeys enrolled as a browser would; booted children without one of the functions a signature check calls.
 */
trait PasskeyFixtures
{
	/**
	 * Creates the passkey table, and has the passkey service's own database handle look for it afresh.
	 *
	 * @return void
	 */
	protected function havePasskeyTable()
	{
		CoreTable::create('passkey');
		\e107::getDb('passkey')->resetTableList();
	}

	/**
	 * Takes away the passkey table and every spent ticket's marker, and has the passkey service's own database handle look for the table afresh.
	 *
	 * @return void
	 */
	protected function dropPasskeyTable()
	{
		\e107::getDb()->createQueryBuilder()->delete('tmp')->whereLike('tmp_ip', 'pk%')->execute();
		CoreTable::drop('passkey');
		\e107::getDb('passkey')->resetTableList();
	}

	/**
	 * @param int $userId
	 * @param int $join the account's user_join it is stored under
	 * @param array $columns stored in place of the defaults
	 * @return array the row as stored
	 */
	protected function plantPasskey($userId, $join, array $columns = array())
	{
		$credentialId = Random::bytes(16);
		$db = \e107::getDb();
		$db->createQueryBuilder()->insert('passkey')->values($columns + array(
			'passkey_user_id'         => $userId,
			'passkey_user_join'       => $join,
			'passkey_credential_hash' => hash('sha256', $credentialId),
			'passkey_credential_id'   => Base64Url::encode($credentialId),
			'passkey_public_key'      => Base64Url::encode('cose'),
			'passkey_algorithm'       => -7,
			'passkey_user_handle'     => Base64Url::encode(Random::bytes(32)),
			'passkey_rp_id'           => 'example.org',
			'passkey_transports'      => 'internal',
			'passkey_name'            => 'Planted',
			'passkey_created'         => 100,
		))->execute();

		return self::passkeyRow((int) $db->lastInsertId());
	}

	/**
	 * @param int $id
	 * @return array|null the passkey's row, null when there is none
	 */
	protected static function passkeyRow($id)
	{
		$row = \e107::getDb()->createQueryBuilder()->select('*')->from('passkey')->where('passkey_id', $id)->fetchRow();

		return array() === $row ? null : $row;
	}

	/**
	 * Begins and finishes adding a passkey, the browser answering at https:// and the relying party's ID.
	 *
	 * @param Passkeys $passkeys
	 * @param int $userId
	 * @param SoftwareAuthenticator $authenticator
	 * @param string $name
	 * @return Passkey
	 */
	protected function enrol(Passkeys $passkeys, $userId, SoftwareAuthenticator $authenticator, $name)
	{
		$sessionKey = 'enrolling session';
		$ceremony = $passkeys->beginRegistration($userId, 'login', 'Display', $sessionKey, $name);

		return $this->finishWithAnswer($passkeys, $ceremony->getTicket(), $ceremony, $userId, $sessionKey, $authenticator);
	}

	/**
	 * Finishes adding a passkey, the browser answering at https:// and the relying party's ID.
	 *
	 * @param Passkeys $passkeys
	 * @param string $ticket
	 * @param Ceremony $ceremony whose options the authenticator answers
	 * @param int $userId
	 * @param string $sessionKey
	 * @param SoftwareAuthenticator $authenticator
	 * @return Passkey
	 */
	protected function finishWithAnswer(Passkeys $passkeys, $ticket, Ceremony $ceremony, $userId, $sessionKey, SoftwareAuthenticator $authenticator)
	{
		$options = $ceremony->getOptions();

		return $passkeys->finishRegistration($ticket, $this->answer($ceremony, 'https://'.$options['rp']['id'], $authenticator), $userId, $sessionKey);
	}

	/**
	 * @param Ceremony $ceremony
	 * @param string $origin where the browser says it was
	 * @param SoftwareAuthenticator $authenticator
	 * @return string the browser's answer
	 */
	protected function answer(Ceremony $ceremony, $origin, SoftwareAuthenticator $authenticator)
	{
		$options = $ceremony->getOptions();

		return $authenticator->create($options['rp']['id'], $origin, $options['challenge'], Base64Url::decode($options['user']['id']));
	}

	/**
	 * @param Ceremony $ceremony a sign-in's
	 * @param SoftwareAuthenticator $authenticator
	 * @param array $tamper as {@see SoftwareAuthenticator::get()} takes it
	 * @param string $origin where the browser says it was
	 * @return string the browser's answer
	 */
	protected static function answerToSignIn(Ceremony $ceremony, SoftwareAuthenticator $authenticator, array $tamper = array(), $origin = 'https://example.org')
	{
		$options = $ceremony->getOptions();

		return $authenticator->get($options['rpId'], $origin, $options['challenge'], $tamper);
	}

	/**
	 * @param int $since a time
	 * @return void
	 */
	protected static function forgetFailedSignInNotesSince($since)
	{
		\e107::getDb()->createQueryBuilder()->delete('generic')->where('gen_type', 'failed_login')->where('gen_datestamp', '>=', $since)->execute();
	}

	/**
	 * @param string|null $address only those noted against it; null for every address
	 * @return string[] the failed sign-in notes, oldest first
	 */
	protected static function failedSignInNotes($address = null)
	{
		$notes = \e107::getDb()->createQueryBuilder()->select('gen_chardata')->from('generic')->where('gen_type', 'failed_login');

		if(null !== $address)
		{
			$notes->where('gen_ip', $address);
		}

		return array_column($notes->orderBy('gen_id', 'ASC')->fetchAll(), 'gen_chardata');
	}

	/**
	 * The real service on the passkey handle, with example.org's relying party when $available and none otherwise; it mails nobody.
	 *
	 * @param bool $available
	 * @param bool $switchedOn
	 * @param string[] $told the obstacles it is told of
	 * @return Passkeys
	 */
	protected function examplePasskeys($available, $switchedOn = true, array $told = array())
	{
		return new Passkeys(
			\e107::getDb('passkey'),
			\e107::getSealedToken('passkey'),
			$switchedOn,
			function () use ($told) { return $told; },
			$available ? new RelyingParty('example.org', array('https://example.org')) : null,
			'Example',
			'time',
			function () {}
		);
	}

	/**
	 * @return array[] {@see PasskeyFixtures::examplePasskeys()}'s availability and the obstacles it is told of, for each service that cannot use passkeys at the Site URL
	 */
	protected static function unavailableAtTheSiteUrl()
	{
		return array(
			array(false, array()),
			array(true, array(Passkeys::OBSTACLE_OPENSSL)),
			array(true, array(Passkeys::OBSTACLE_OTHER_ADDRESS, Passkeys::OBSTACLE_OPENSSL)),
		);
	}

	/**
	 * @return string[] the OpenSSL functions a signature check calls, for a child to go without one at a time
	 */
	protected static function verifiersFunctions()
	{
		return array('openssl_verify', 'openssl_pkey_get_public');
	}

	/**
	 * Fails unless the child exits 0 having printed one line that starts with $marker.
	 *
	 * @param string $function disabled in the child, or '' for none
	 * @param string $php run once e107 has booted; prints its answer as JSON after $marker
	 * @param string $marker
	 * @return mixed the child's answer
	 */
	protected function answerOfABootedChildWithout($function, $php, $marker)
	{
		list($output, $status) = $this->runInBootedCli($php, '' === $function ? '' : '-d disable_functions='.$function);

		self::assertSame(0, $status, implode("\n", $output));

		return self::reportedAfter($output, $marker, 'the child without '.$function);
	}

	/**
	 * @param string $reason the {@see \e107\Passkey\Refusal::getReason()} the call must throw
	 * @param callable $call
	 * @param string $message
	 * @return void
	 */
	protected function assertRefused($reason, callable $call, $message = '')
	{
		try
		{
			$call();
		}
		catch(\e107\Passkey\Refusal $refusal)
		{
			self::assertSame($reason, $refusal->getReason(), $message);

			return;
		}

		self::fail('not refused, though it should have been for "'.$reason.'" '.$message);
	}

	/**
	 * @param callable[] $calls each of which must throw an InvalidArgumentException that says why
	 * @return void
	 */
	protected static function assertEachRefusedAsAnInvalidArgument(array $calls)
	{
		foreach($calls as $index => $call)
		{
			try
			{
				$call();
				self::fail('call '.$index.' was not refused');
			}
			catch(InvalidArgumentException $expected)
			{
				self::assertNotSame('', $expected->getMessage());
			}
		}
	}

	/**
	 * @param AccountSession[] $sessions
	 * @return string[] their handles, in the same order
	 */
	protected static function handles(array $sessions)
	{
		return array_map(function (AccountSession $session)
		{
			return $session->handle();
		}, $sessions);
	}
}
