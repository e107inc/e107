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
use e107\Database\QueryBuilder;
use e107\Security\Base64Url;
use e107\Security\Random;
use e107\Security\RandomException;
use e107\Security\SealedToken;
use e107\WebAuthn\Assertion;
use e107\WebAuthn\Credential;
use e107\WebAuthn\RelyingParty;
use e107\WebAuthn\Registration;
use InvalidArgumentException;

/**
 * What the rest of core may do with passkeys; {@see \e107::getPasskeys()} builds it for the request.
 */
class Passkeys
{
	const OBSTACLE_TABLE = 'table';

	const OBSTACLE_ADDRESS = 'address';

	const OBSTACLE_OTHER_ADDRESS = 'other_address';

	const OBSTACLE_OPENSSL = 'openssl';

	const OBSTACLE_OTHER_SIGN_IN = 'alt_auth';

	const MOST_PER_ACCOUNT = 10;

	/** @var string */
	private static $table = 'passkey';

	/** @var string[] */
	private static $toldObstacles = array(self::OBSTACLE_OTHER_ADDRESS, self::OBSTACLE_OPENSSL, self::OBSTACLE_OTHER_SIGN_IN);

	/** @var int bytes */
	private static $largestResponse = 65536;

	/** @var ConnectionInterface */
	private $db;

	/** @var Tickets */
	private $tickets;

	/** @var bool */
	private $switchedOn;

	/** @var callable */
	private $tell;

	/** @var string[]|null */
	private $told;

	/** @var RelyingParty|null */
	private $relyingParty;

	/** @var string */
	private $siteName;

	/** @var callable */
	private $clock;

	/** @var callable */
	private $announce;

	/** @var bool|null */
	private $hasTable;

	/**
	 * @internal {@see \e107::getPasskeys()} builds it.
	 * @param ConnectionInterface $db
	 * @param SealedToken $sealed for the purpose 'passkey' alone
	 * @param bool $switchedOn the site's passkeys preference
	 * @param callable $tell returns the obstacles this class cannot see for itself, of {@see Passkeys::OBSTACLE_OTHER_ADDRESS}, {@see Passkeys::OBSTACLE_OPENSSL} and {@see Passkeys::OBSTACLE_OTHER_SIGN_IN}; called once, by the first {@see Passkeys::getObstacles()}
	 * @param RelyingParty|null $relyingParty the site's, from {@see Address::relyingParty()}; null when its address cannot use passkeys
	 * @param string $siteName plain text
	 * @param callable $clock returns the unix time
	 * @param callable $announce given 'added' or 'removed', the account id and the {@see Passkey}, or 'removed_by_admin', 'required' or 'not_required', the account id and null; whatever it throws is ignored
	 */
	public function __construct(ConnectionInterface $db, SealedToken $sealed, $switchedOn, callable $tell, $relyingParty, $siteName, callable $clock, callable $announce)
	{
		if(!is_bool($switchedOn) || !is_string($siteName) || ($relyingParty !== null && !$relyingParty instanceof RelyingParty))
		{
			throw new InvalidArgumentException('Passkeys takes the switch as a bool, the relying party or null, and the site name as a string.');
		}

		$this->db = $db;
		$this->tickets = new Tickets($db, $sealed);
		$this->switchedOn = $switchedOn;
		$this->tell = $tell;
		$this->relyingParty = $relyingParty;
		$this->siteName = $siteName;
		$this->clock = $clock;
		$this->announce = $announce;
	}

	/**
	 * @return bool the site's passkeys preference, whatever stands in the way
	 */
	public function isSwitchedOn()
	{
		return $this->switchedOn;
	}

	/**
	 * @return bool whether passkeys are switched on and nothing is in the way, for this request
	 */
	public function isAvailable()
	{
		return $this->isAvailableDespite(array());
	}

	/**
	 * Call it on a page reached at an address other than the Site URL, before pointing the member there.
	 *
	 * @return bool whether passkeys are switched on and nothing stands in the way but, at most, this request's address
	 */
	public function isAvailableAtSiteUrl()
	{
		return $this->isAvailableDespite(array(self::OBSTACLE_OTHER_ADDRESS));
	}

	/**
	 * @param string[] $tolerated OBSTACLE_* tokens that may stand in the way
	 * @return bool whether passkeys are switched on and nothing else stands in the way; asks for no obstacle while they are off
	 */
	private function isAvailableDespite(array $tolerated)
	{
		return $this->isSwitchedOn() && array() === array_diff($this->getObstacles(), $tolerated);
	}

	/**
	 * @return string[] the OBSTACLE_* tokens of what stands in the way whatever the switch says, empty when nothing does
	 */
	public function getObstacles()
	{
		$found = array();

		if(!$this->hasTable())
		{
			$found[] = self::OBSTACLE_TABLE;
		}

		if($this->relyingParty === null)
		{
			$found[] = self::OBSTACLE_ADDRESS;
		}

		foreach(self::$toldObstacles as $obstacle)
		{
			if(in_array($obstacle, $this->told(), true))
			{
				$found[] = $obstacle;
			}
		}

		return $found;
	}

	/**
	 * @return string[] what the constructor's $tell returned, the first time it is asked
	 */
	private function told()
	{
		if($this->told !== null)
		{
			return $this->told;
		}

		$told = call_user_func($this->tell);

		if(!self::isToldOnly($told))
		{
			throw new InvalidArgumentException('Passkeys sees the table and the site\'s address for itself and is told only of a request at another address, OpenSSL and other sign-in plugins.');
		}

		$this->told = $told;

		return $told;
	}

	/**
	 * @param mixed $obstacles
	 * @return bool whether it is a list of the obstacles this class is told of
	 */
	private static function isToldOnly($obstacles)
	{
		if(!is_array($obstacles))
		{
			return false;
		}

		foreach($obstacles as $obstacle)
		{
			if(!in_array($obstacle, self::$toldObstacles, true))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Call it to show an account its passkeys, whether or not passkeys are available.
	 *
	 * @param int $userId
	 * @return Passkey[] the account's, oldest first, made at every address; empty when they cannot be read
	 */
	public function getPasskeysOf($userId)
	{
		self::requireId($userId);

		return array_map(array($this, 'toPasskey'), $this->readableRowsOf($userId));
	}

	/**
	 * Call it to learn which of a list of accounts hold a passkey, whether or not passkeys are available; one read answers for the whole list, after the look for the table that the service makes once.
	 *
	 * @param int[] $userIds
	 * @return int[] those of the accounts that hold a passkey, in no particular order; empty when that cannot be read
	 */
	public function getAccountsWithPasskeys($userIds)
	{
		if(!is_array($userIds))
		{
			throw new InvalidArgumentException('The accounts are a list of ids.');
		}

		foreach($userIds as $userId)
		{
			self::requireId($userId);
		}

		if(array() === $userIds || !$this->hasTable())
		{
			return array();
		}

		$query = $this->db->createQueryBuilder();
		$query->select('passkey_user_id')
			->from(self::$table)
			->whereIn('passkey_user_id', array_values(array_unique($userIds)))
			->whereExists(self::holdingAccount($query))
			->groupBy('passkey_user_id');

		try
		{
			$rows = $this->read($query);
		}
		catch(Refusal $refusal)
		{
			return array();
		}

		return array_map(function (array $row)
		{
			return (int) $row['passkey_user_id'];
		}, $rows);
	}

	/**
	 * @param Passkey $passkey
	 * @return bool whether it was made for the site's address, wherever this request is and whatever else stands in the way
	 */
	public function isForThisSite(Passkey $passkey)
	{
		return $this->relyingParty !== null && $passkey->getRelyingPartyId() === $this->relyingParty->getId();
	}

	/**
	 * Call it before signing an account in any way but with a passkey; it costs one indexed read, and none once the table is known to be missing.
	 * It is the account's choice alone: it looks at neither the site's switch nor another sign-in plugin, and a plugin that signs a member in calls {@see \e_user::login()}, which looks at all three.
	 *
	 * @param int $userId
	 * @return bool whether the account always asks for a passkey; false when the database update has not made the table or its column yet
	 * @throws Refusal 'storage' when it cannot be read for any other reason, which leaves unknown whether the account asks
	 */
	public function isRequiredFor($userId)
	{
		self::requireId($userId);

		if(false === $this->hasTable)
		{
			return false;
		}

		$query = $this->db->createQueryBuilder();
		$query->select('passkey_id')
			->from(self::$table)
			->where('passkey_user_id', $userId)
			->where('passkey_required', 1)
			->whereExists(self::holdingAccount($query))
			->limit(1);

		try
		{
			return array() !== $this->read($query);
		}
		catch(Refusal $refusal)
		{
			if($this->awaitsTheUpdate())
			{
				return false;
			}

			throw $refusal;
		}
	}

	/**
	 * Call it only once the member has confirmed their current password; unless the account already asks, it ends the account's other sessions and mails the member.
	 *
	 * @param int $userId
	 * @return void
	 * @throws Refusal 'unavailable', 'account', 'required' (the account has no passkey made for the site's address) or 'storage'
	 */
	public function requireFor($userId)
	{
		self::requireId($userId);

		if(!$this->isAvailable())
		{
			throw new Refusal('unavailable');
		}

		$join = $this->joinOf($userId);
		$rows = $this->rowsOf($userId, $join);

		if($this->isRequiredForThisSiteIn($rows))
		{
			return;
		}

		$query = $this->db->createQueryBuilder();
		$written = $query->update(self::$table)
			->set('passkey_required', 1)
			->where('passkey_user_id', $userId)
			->where('passkey_user_join', $join)
			->whereExists(self::anyOf($query, self::passkeysOf($query, $userId, $join)->where('passkey_rp_id', $this->relyingParty->getId())))
			->execute();

		if(false === $written)
		{
			throw new Refusal($this->awaitsTheUpdate() ? 'unavailable' : 'storage');
		}

		if(0 === (int) $written)
		{
			if($this->isRequiredForThisSiteIn($this->rowsOf($userId, $join)))
			{
				return;
			}

			throw new Refusal('required');
		}

		$this->announce('required', $userId);
	}

	/**
	 * Call it only once the member has confirmed their current password; works whether or not passkeys are available, and unless the account did not ask, mails the member.
	 *
	 * @param int $userId
	 * @return void
	 * @throws Refusal 'storage'
	 */
	public function stopRequiringFor($userId)
	{
		self::requireId($userId);

		if(!$this->hasTable())
		{
			return;
		}

		$query = $this->db->createQueryBuilder();
		$stopped = $query->update(self::$table)
			->set('passkey_required', 0)
			->where('passkey_user_id', $userId)
			->where('passkey_required', 1)
			->whereExists(self::holdingAccount($query))
			->execute();

		if(false === $stopped)
		{
			if($this->awaitsTheUpdate())
			{
				return;
			}

			throw new Refusal('storage');
		}

		if($stopped > 0)
		{
			$this->announce('not_required', $userId);
		}
	}

	/**
	 * Call it to tell an administrator how many accounts depend on the site's address, whether or not passkeys are available.
	 *
	 * @return int how many accounts always ask for a passkey; 0 when that cannot be read
	 */
	public function countAccountsRequiringPasskeys()
	{
		if(!$this->hasTable())
		{
			return 0;
		}

		$query = $this->db->createQueryBuilder();
		$query->selectRaw('COUNT(DISTINCT passkey_user_id) AS accounts')
			->from(self::$table)
			->where('passkey_required', 1)
			->whereExists(self::holdingAccount($query));

		try
		{
			$rows = $this->read($query);

			return (int) $rows[0]['accounts'];
		}
		catch(Refusal $refusal)
		{
			return 0;
		}
	}

	/**
	 * Call it only once the member has confirmed their current password.
	 *
	 * @param int $userId
	 * @param string $loginName shown by the browser and the passkey provider
	 * @param string $displayName shown by the browser and the passkey provider
	 * @param string $sessionKey what ties the ceremony to the session it began in
	 * @param string $name untrusted: what the member calls the passkey, kept trimmed in the ticket
	 * @return Ceremony
	 * @throws Refusal 'unavailable', 'name', 'account', 'cap' or 'storage'
	 */
	public function beginRegistration($userId, $loginName, $displayName, $sessionKey, $name)
	{
		self::requireId($userId);
		self::requireSessionKey($sessionKey);

		if(!is_string($loginName) || !is_string($displayName) || !is_string($name))
		{
			throw new InvalidArgumentException('A login name, a display name and a name are strings.');
		}

		if(!$this->isAvailable())
		{
			throw new Refusal('unavailable');
		}

		$name = self::validName($name);
		$join = $this->joinOf($userId);
		$rows = $this->rowsOf($userId, $join);

		if(count($rows) >= self::MOST_PER_ACCOUNT)
		{
			throw new Refusal('cap');
		}

		$handle = null;
		$excluded = array();

		foreach($rows as $row)
		{
			if($handle === null && 32 === strlen((string) Base64Url::decode((string) $row['passkey_user_handle'])))
			{
				$handle = $row['passkey_user_handle'];
			}

			if($row['passkey_rp_id'] === $this->relyingParty->getId() && '' !== (string) Base64Url::decode((string) $row['passkey_credential_id']))
			{
				$excluded[] = array('type' => 'public-key', 'id' => $row['passkey_credential_id']) + ('' === $row['passkey_transports'] ? array() : array('transports' => explode(',', $row['passkey_transports'])));
			}
		}

		if($handle === null)
		{
			$handle = Base64Url::encode(self::randomBytes(32));
		}

		$challenge = Base64Url::encode(self::randomBytes(32));
		$algorithms = array();

		foreach(Registration::ALGORITHMS as $algorithm)
		{
			$algorithms[] = array('type' => 'public-key', 'alg' => $algorithm);
		}

		return new Ceremony(array(
			'rp'                     => array('id' => $this->relyingParty->getId(), 'name' => '' === $this->siteName ? $this->relyingParty->getId() : $this->siteName),
			'user'                   => array('id' => $handle, 'name' => $loginName, 'displayName' => $displayName),
			'challenge'              => $challenge,
			'pubKeyCredParams'       => $algorithms,
			'timeout'                => Tickets::TIMEOUT,
			'excludeCredentials'     => $excluded,
			'authenticatorSelection' => array('residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'),
			'attestation'            => 'none',
		), $this->tickets->issue('register', $challenge, array('u' => $userId, 'j' => $join, 's' => $sessionKey, 'h' => $handle, 'n' => $name)));
	}

	/**
	 * The ticket is spent before the browser's answer is read, so a refused answer cannot be sent again.
	 *
	 * @param string $ticket untrusted, from {@see Ceremony::getTicket()}
	 * @param string $response untrusted: the browser's RegistrationResponseJSON
	 * @param int $userId the signed-in account
	 * @param string $sessionKey as given to {@see Passkeys::beginRegistration()}
	 * @return Passkey named as given to {@see Passkeys::beginRegistration()}
	 * @throws Refusal 'unavailable', 'ticket', 'account', 'cap', 'response', 'duplicate' or 'storage'
	 */
	public function finishRegistration($ticket, $response, $userId, $sessionKey)
	{
		self::requireId($userId);
		self::requireSessionKey($sessionKey);

		if(!is_string($ticket) || !is_string($response))
		{
			throw new InvalidArgumentException('A ticket and a response are strings.');
		}

		if(!$this->isAvailable())
		{
			throw new Refusal('unavailable');
		}

		$claims = $this->tickets->open($ticket, 'register');

		if(
			!isset($claims['u'], $claims['j'], $claims['s'], $claims['h'], $claims['n'])
			|| $claims['u'] !== $userId
			|| !is_string($claims['j'])
			|| !is_string($claims['s'])
			|| !hash_equals($claims['s'], $sessionKey)
			|| !is_string($claims['h'])
			|| 32 !== strlen((string) Base64Url::decode($claims['h']))
			|| !is_string($claims['n'])
			|| $claims['n'] !== self::trimmedName($claims['n'])
		)
		{
			throw new Refusal('ticket');
		}

		$this->tickets->spend($claims);

		$join = $this->joinOf($userId);

		if($join !== $claims['j'])
		{
			throw new Refusal('ticket');
		}

		$rows = $this->rowsOf($userId, $join);

		if(count($rows) >= self::MOST_PER_ACCOUNT)
		{
			throw new Refusal('cap');
		}

		if(strlen($response) > self::$largestResponse)
		{
			throw new Refusal('response');
		}

		try
		{
			$credential = Registration::fromJson($response)->verify($this->relyingParty, $claims['c']);
		}
		catch(\Exception $e)
		{
			throw new Refusal('response');
		}
		catch(\Throwable $e)
		{
			throw new Refusal('response');
		}

		$created = (int) call_user_func($this->clock);
		$signCount = $credential->getSignCount();

		$stored = $this->store($userId, $join, array(
			'passkey_user_id'         => $userId,
			'passkey_user_join'       => $join,
			'passkey_credential_hash' => hash('sha256', $credential->getId()),
			'passkey_credential_id'   => Base64Url::encode($credential->getId()),
			'passkey_public_key'      => Base64Url::encode($credential->getPublicKey()),
			'passkey_algorithm'       => $credential->getAlgorithm(),
			'passkey_sign_count'      => self::storedCount($signCount),
			'passkey_backup_eligible' => $credential->isBackupEligible() ? 1 : 0,
			'passkey_user_handle'     => $claims['h'],
			'passkey_rp_id'           => $this->relyingParty->getId(),
			'passkey_transports'      => implode(',', $credential->getTransports()),
			'passkey_name'            => $claims['n'],
			'passkey_created'         => $created,
			'passkey_last_used'       => 0,
		));

		if(1 !== $stored)
		{
			throw new Refusal(1062 === (int) $this->db->getLastErrorNumber() ? 'duplicate' : 'storage');
		}

		$passkey = new Passkey((int) $this->db->lastInsertId(), $userId, $claims['n'], $created, 0, $this->relyingParty->getId());
		$this->announce('added', $userId, $passkey);

		return $passkey;
	}

	/**
	 * @return Ceremony that any passkey made for the site's address can answer
	 * @throws Refusal 'unavailable' or 'storage'
	 */
	public function beginSignIn()
	{
		if(!$this->isAvailable())
		{
			throw new Refusal('unavailable');
		}

		$challenge = Base64Url::encode(self::randomBytes(32));

		return new Ceremony(array(
			'rpId'             => $this->relyingParty->getId(),
			'challenge'        => $challenge,
			'timeout'          => Tickets::TIMEOUT,
			'allowCredentials' => array(),
			'userVerification' => 'required',
		), $this->tickets->issue('signin', $challenge, array()));
	}

	/**
	 * The ticket is spent before the browser's answer is read, so one ticket signs in once at most. The account is the stored passkey's; the answer never chooses it.
	 *
	 * @param string $ticket untrusted, from the {@see Ceremony::getTicket()} of {@see Passkeys::beginSignIn()}
	 * @param string $response untrusted: the browser's AuthenticationResponseJSON
	 * @return Passkey the stored passkey that answered; {@see Passkey::getUserId()} is the account it signs in
	 * @throws Refusal 'unavailable', 'ticket', 'response', 'account' or 'storage'
	 */
	public function verifySignIn($ticket, $response)
	{
		if(!is_string($ticket) || !is_string($response))
		{
			throw new InvalidArgumentException('A ticket and a response are strings.');
		}

		if(!$this->isAvailable())
		{
			throw new Refusal('unavailable');
		}

		if(strlen($response) > self::$largestResponse)
		{
			throw new Refusal('response');
		}

		$claims = $this->tickets->open($ticket, 'signin');
		$this->tickets->spend($claims);

		try
		{
			$assertion = Assertion::fromJson($response);
		}
		catch(\Exception $e)
		{
			throw new Refusal('response');
		}
		catch(\Throwable $e)
		{
			throw new Refusal('response');
		}

		$row = $this->answeringRow($assertion->getCredentialId());
		$credential = self::credentialOf($row);
		$handle = Base64Url::decode((string) $row['passkey_user_handle']);

		if(!is_string($handle) || '' === $handle)
		{
			throw new Refusal('storage');
		}

		try
		{
			$signCount = $assertion->verify($this->relyingParty, $claims['c'], $credential, $handle);
		}
		catch(\Exception $e)
		{
			throw new Refusal('response');
		}
		catch(\Throwable $e)
		{
			throw new Refusal('response');
		}

		if(!$credential->isBackupEligible() && !(0 === $credential->getSignCount() && 0 === $signCount))
		{
			$this->claim($row, $signCount);
		}

		if($this->joinOf((int) $row['passkey_user_id']) !== (string) $row['passkey_user_join'])
		{
			throw new Refusal('account');
		}

		return $this->toPasskey($row);
	}

	/**
	 * Call it once the account that {@see Passkeys::verifySignIn()} returned the passkey for may sign in, before a plugin can take the sign-in over.
	 *
	 * @param Passkey $passkey
	 * @return void
	 */
	public function recordUse(Passkey $passkey)
	{
		$this->db->createQueryBuilder()->update(self::$table)
			->set('passkey_last_used', (int) call_user_func($this->clock))
			->where('passkey_id', $passkey->getId())
			->where('passkey_user_id', $passkey->getUserId())
			->execute();
	}

	/**
	 * @param int $userId
	 * @param int $passkeyId
	 * @param string $name untrusted
	 * @return bool false when the passkey is not that account's or nothing could be stored
	 * @throws Refusal 'name'
	 */
	public function rename($userId, $passkeyId, $name)
	{
		self::requireId($userId);
		self::requireId($passkeyId);

		if(!is_string($name))
		{
			throw new InvalidArgumentException('A name is a string.');
		}

		$name = self::validName($name);
		$row = $this->ownedRow($userId, $passkeyId);

		return $row !== null && false !== $this->db->createQueryBuilder()->update(self::$table)
			->set('passkey_name', $name)
			->where('passkey_id', $passkeyId)
			->where('passkey_user_id', $userId)
			->where('passkey_user_join', $row['passkey_user_join'])
			->execute();
	}

	/**
	 * Announces the removal; works whether or not passkeys are available.
	 *
	 * @param int $userId
	 * @param int $passkeyId
	 * @return bool false when the passkey is not that account's or could not be removed
	 * @throws Refusal 'required' when the account always asks for a passkey and this is its last made for the site's address
	 */
	public function remove($userId, $passkeyId)
	{
		self::requireId($userId);
		self::requireId($passkeyId);

		$row = $this->ownedRow($userId, $passkeyId);

		if($row === null)
		{
			return false;
		}

		if(!isset($row['passkey_required']) || !$this->isForThisSite($this->toPasskey($row)))
		{
			$deleted = $this->deleteRow($row);
		}
		elseif(!$deleted = $this->deleteUnlessLastRequired($row))
		{
			$rows = $this->readableRowsOf($userId);

			if(null !== $this->ownedRow($userId, $passkeyId) && self::isRequiredIn($rows) && 1 === $this->countForThisSite($rows))
			{
				throw new Refusal('required');
			}
		}

		if(!$deleted)
		{
			return false;
		}

		$this->announce('removed', $userId, $this->toPasskey($row));

		return true;
	}

	/**
	 * Call it for an administrator removing an account's passkeys, whether or not passkeys are available; the member is told an administrator removed them.
	 *
	 * @param int $userId
	 * @return Passkey[] what this call removed, oldest first, which may not be all the account holds; empty when there was nothing, or nothing could be read or removed
	 */
	public function removeAllByAdmin($userId)
	{
		self::requireId($userId);

		$removed = array();

		foreach($this->readableRowsOf($userId) as $row)
		{
			if($this->deleteRow($row))
			{
				$removed[] = $this->toPasskey($row);
			}
		}

		if(array() !== $removed)
		{
			$this->announce('removed_by_admin', $userId);
		}

		return $removed;
	}

	/**
	 * For an account that is being deleted: removes the passkeys stored under its id, whoever held the id before, and announces nothing.
	 *
	 * @param int $userId
	 * @return int|false how many were removed; false when they could not be, and every one is still stored
	 */
	public function forgetAccount($userId)
	{
		self::requireId($userId);

		if(!$this->hasTable())
		{
			return 0;
		}

		$removed = $this->db->createQueryBuilder()->delete(self::$table)->where('passkey_user_id', $userId)->execute();

		return false === $removed ? false : (int) $removed;
	}

	/**
	 * After accounts were deleted in bulk: removes every passkey whose account is gone or whose id now belongs to a later account, and announces nothing.
	 *
	 * @return int how many were removed
	 */
	public function forgetDeletedAccounts()
	{
		if(!$this->hasTable())
		{
			return 0;
		}

		$query = $this->db->createQueryBuilder();

		return (int) $query->delete(self::$table)->whereNotExists(self::holdingAccount($query))->execute();
	}

	/**
	 * @param QueryBuilder $query the query it goes into
	 * @return QueryBuilder a subquery for the account that still holds the passkey's user id and user_join
	 */
	private static function holdingAccount(QueryBuilder $query)
	{
		return $query->newSubQuery()
			->select('user_id')
			->from('user')
			->whereColumn('user_id', 'passkey_user_id')
			->whereColumn('user_join', 'passkey_user_join');
	}

	/**
	 * @param QueryBuilder $query the query it goes into
	 * @param int $userId
	 * @param string $join
	 * @return QueryBuilder a subquery for the account's passkeys, to narrow and hand to {@see Passkeys::anyOf()}
	 */
	private static function passkeysOf(QueryBuilder $query, $userId, $join)
	{
		return $query->newSubQuery()
			->select('passkey_id')
			->from(self::$table)
			->where('passkey_user_id', $userId)
			->where('passkey_user_join', $join);
	}

	/**
	 * @param QueryBuilder $query the UPDATE or DELETE of the passkey table it goes into
	 * @param QueryBuilder $passkeys from {@see Passkeys::passkeysOf()}
	 * @return QueryBuilder a subquery with a row when there is any of them
	 */
	private static function anyOf(QueryBuilder $query, QueryBuilder $passkeys)
	{
		return $query->newSubQuery()->select('passkey_id')->fromSub($passkeys->limit(1), 'own_passkey');
	}

	/**
	 * @param array[] $rows an account's
	 * @return bool whether one made for the site's address asks for a passkey every time
	 */
	private function isRequiredForThisSiteIn(array $rows)
	{
		foreach($rows as $row)
		{
			if(!empty($row['passkey_required']) && $this->isForThisSite($this->toPasskey($row)))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array[] $rows an account's
	 * @return bool whether any of them asks for a passkey every time
	 */
	private static function isRequiredIn(array $rows)
	{
		foreach($rows as $row)
		{
			if(!empty($row['passkey_required']))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array[] $rows an account's
	 * @return int how many of them were made for the site's address
	 */
	private function countForThisSite(array $rows)
	{
		$count = 0;

		foreach($rows as $row)
		{
			if($this->isForThisSite($this->toPasskey($row)))
			{
				$count++;
			}
		}

		return $count;
	}

	/**
	 * @return bool whether the last statement failed for want of the table or a column the database update makes
	 */
	private function awaitsTheUpdate()
	{
		return in_array((int) $this->db->getLastErrorNumber(), array(1054, 1146), true);
	}

	/**
	 * @return bool
	 */
	private function hasTable()
	{
		if($this->hasTable === null)
		{
			$this->hasTable = (bool) $this->db->isTable(self::$table);
		}

		return $this->hasTable;
	}

	/**
	 * @param int $userId
	 * @return string the account's user_join, in decimal
	 * @throws Refusal 'account' when there is no such account, 'storage' when it cannot be read
	 */
	private function joinOf($userId)
	{
		$rows = $this->read($this->db->createQueryBuilder()->select('user_join')->from('user')->where('user_id', $userId));

		if(array() === $rows)
		{
			throw new Refusal('account');
		}

		return (string) $rows[0]['user_join'];
	}

	/**
	 * @param int $userId
	 * @return array[] the account's rows, oldest first; empty when there is no table, no account or no reading them
	 */
	private function readableRowsOf($userId)
	{
		if(!$this->hasTable())
		{
			return array();
		}

		try
		{
			return $this->rowsOf($userId, $this->joinOf($userId));
		}
		catch(Refusal $refusal)
		{
			return array();
		}
	}

	/**
	 * @param int $userId
	 * @param string $join
	 * @return array[] the account's rows, oldest first
	 * @throws Refusal 'storage'
	 */
	private function rowsOf($userId, $join)
	{
		return $this->read($this->db->createQueryBuilder()
			->select('*')
			->from(self::$table)
			->where('passkey_user_id', $userId)
			->where('passkey_user_join', $join)
			->orderBy('passkey_created', 'ASC')
			->addOrderBy('passkey_id', 'ASC'));
	}

	/**
	 * @param int $userId
	 * @param int $passkeyId
	 * @return array|null the row, when it is the account's
	 */
	private function ownedRow($userId, $passkeyId)
	{
		if(!$this->hasTable())
		{
			return null;
		}

		try
		{
			$rows = $this->read($this->db->createQueryBuilder()
				->select('*')
				->from(self::$table)
				->where('passkey_id', $passkeyId)
				->where('passkey_user_id', $userId)
				->where('passkey_user_join', $this->joinOf($userId)));
		}
		catch(Refusal $refusal)
		{
			return null;
		}

		return array() === $rows ? null : $rows[0];
	}

	/**
	 * @param array $row as read from the table
	 * @return bool whether this call deleted it
	 */
	private function deleteRow(array $row)
	{
		return 1 === $this->deletionOf($row)->execute();
	}

	/**
	 * @param array $row as read from the table, made for the site's address
	 * @return bool whether this call deleted it; false too when the account always asks for a passkey and has no other made for the site's address
	 */
	private function deleteUnlessLastRequired(array $row)
	{
		$query = $this->deletionOf($row);
		$own = function () use ($query, $row) { return self::passkeysOf($query, (int) $row['passkey_user_id'], $row['passkey_user_join']); };

		return 1 === $query->where(function (QueryBuilder $where) use ($query, $own, $row)
		{
			$where->whereNotExists(self::anyOf($query, $own()->where('passkey_required', 1)))
				->orWhereExists(self::anyOf($query, $own()->where('passkey_rp_id', $row['passkey_rp_id'])->where('passkey_id', '!=', (int) $row['passkey_id'])));
		})->execute();
	}

	/**
	 * @param array $row as read from the table
	 * @return QueryBuilder the statement that deletes it
	 */
	private function deletionOf(array $row)
	{
		return $this->db->createQueryBuilder()->delete(self::$table)
			->where('passkey_id', (int) $row['passkey_id'])
			->where('passkey_user_id', (int) $row['passkey_user_id'])
			->where('passkey_user_join', $row['passkey_user_join']);
	}

	/**
	 * Stores a passkey that asks when the account's others do, as they stand when it is stored; without the setting where the database update has not made its column yet.
	 *
	 * @param int $userId
	 * @param string $join
	 * @param array<string, mixed> $values
	 * @return int|bool how many rows were stored; false when it failed
	 */
	private function store($userId, $join, array $values)
	{
		$query = $this->db->createQueryBuilder();
		$source = $query->newSubQuery()->selectRaw('COALESCE(MAX(passkey_required), 0)')->from(self::$table)->where('passkey_user_id', $userId)->where('passkey_user_join', $join);

		foreach($values as $column => $value)
		{
			$source->selectLiteral($value, $column);
		}

		$stored = $query->insert(self::$table)->insertUsing(array_merge(array('passkey_required'), array_keys($values)), $source)->execute();

		return false === $stored && $this->awaitsTheUpdate() ? $this->db->createQueryBuilder()->insert(self::$table)->values($values)->execute() : $stored;
	}

	/**
	 * @param string $credentialId raw, as the browser's answer names it
	 * @return array the stored passkey with exactly that ID, made for the site's address
	 * @throws Refusal 'response' when there is none, 'storage' when it cannot be read
	 */
	private function answeringRow($credentialId)
	{
		$rows = $this->read($this->db->createQueryBuilder()
			->select('*')
			->from(self::$table)
			->where('passkey_credential_hash', hash('sha256', $credentialId))
			->where('passkey_rp_id', $this->relyingParty->getId()));

		foreach($rows as $row)
		{
			if(hash_equals((string) Base64Url::decode((string) $row['passkey_credential_id']), $credentialId))
			{
				return $row;
			}
		}

		throw new Refusal('response');
	}

	/**
	 * @param array $row a stored passkey whose sign count the answer just verified against
	 * @param int|float $signCount what the authenticator sent
	 * @return void
	 * @throws Refusal 'response' when the stored count is no longer the one verified against, 'storage' when it could not be stored
	 */
	private function claim(array $row, $signCount)
	{
		$claimed = $this->db->createQueryBuilder()->update(self::$table)
			->set('passkey_sign_count', self::storedCount($signCount))
			->where('passkey_id', (int) $row['passkey_id'])
			->where('passkey_sign_count', (string) $row['passkey_sign_count'])
			->execute();

		if(false === $claimed)
		{
			throw new Refusal('storage');
		}

		if(1 !== $claimed)
		{
			throw new Refusal('response');
		}
	}

	/**
	 * @param array $row
	 * @return Credential
	 * @throws Refusal 'storage' when the row does not hold one
	 */
	private static function credentialOf(array $row)
	{
		$signCount = (string) $row['passkey_sign_count'];
		$backupEligible = array('0' => false, '1' => true);
		$eligibility = (string) $row['passkey_backup_eligible'];

		try
		{
			return new Credential(
				(string) Base64Url::decode((string) $row['passkey_credential_id']),
				(string) Base64Url::decode((string) $row['passkey_public_key']),
				(int) $row['passkey_algorithm'],
				ctype_digit($signCount) ? $signCount + 0 : null,
				isset($backupEligible[$eligibility]) ? $backupEligible[$eligibility] : null
			);
		}
		catch(InvalidArgumentException $e)
		{
			throw new Refusal('storage');
		}
	}

	/**
	 * @param int|float $signCount
	 * @return int|string as the sign count column takes it, on 32-bit PHP too
	 */
	private static function storedCount($signCount)
	{
		return is_int($signCount) ? $signCount : sprintf('%.0f', $signCount);
	}

	/**
	 * @param QueryBuilder $query
	 * @return array[] every row
	 * @throws Refusal 'storage'
	 */
	private function read(QueryBuilder $query)
	{
		if(false === $query->execute())
		{
			throw new Refusal('storage');
		}

		$rows = array();

		while(is_array($row = $this->db->fetch()))
		{
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * @param array $row
	 * @return Passkey
	 */
	private function toPasskey(array $row)
	{
		return new Passkey(
			(int) $row['passkey_id'],
			(int) $row['passkey_user_id'],
			(string) $row['passkey_name'],
			(int) $row['passkey_created'],
			(int) $row['passkey_last_used'],
			(string) $row['passkey_rp_id']
		);
	}

	/**
	 * @param string $event
	 * @param int $userId
	 * @param Passkey|null $passkey
	 * @return void
	 */
	private function announce($event, $userId, $passkey = null)
	{
		try
		{
			call_user_func($this->announce, $event, $userId, $passkey);
		}
		catch(\Exception $e)
		{
			return;
		}
		catch(\Throwable $e)
		{
			return;
		}
	}

	/**
	 * @param string $name
	 * @return string {@see Passkeys::trimmedName()}
	 * @throws Refusal 'name' when that is null
	 */
	private static function validName($name)
	{
		$trimmed = self::trimmedName($name);

		if($trimmed === null)
		{
			throw new Refusal('name');
		}

		return $trimmed;
	}

	/**
	 * @param string $name
	 * @return string|null trimmed, or null unless it is then 1 to 100 characters of UTF-8 with a letter, number, punctuation mark or symbol among them that is not a blank filler (U+115F, U+1160, U+3164, U+FFA0, U+2800), and no control, private-use, line or paragraph separator or bidirectional control character
	 */
	private static function trimmedName($name)
	{
		$name = trim($name);

		return 1 === preg_match('/\A(?=.*(?![\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}])[\p{L}\p{N}\p{P}\p{S}])[^\p{Cc}\p{Co}\p{Zl}\p{Zp}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]{1,100}\z/su', $name) ? $name : null;
	}

	/**
	 * @param int $length
	 * @return string
	 * @throws Refusal 'storage'
	 */
	private static function randomBytes($length)
	{
		try
		{
			return Random::bytes($length);
		}
		catch(RandomException $e)
		{
			throw new Refusal('storage');
		}
	}

	/**
	 * @param mixed $id
	 * @return void
	 */
	private static function requireId($id)
	{
		if(!is_int($id) || $id < 1)
		{
			throw new InvalidArgumentException('An id is a positive integer.');
		}
	}

	/**
	 * @param mixed $sessionKey
	 * @return void
	 */
	private static function requireSessionKey($sessionKey)
	{
		if(!is_string($sessionKey) || '' === $sessionKey)
		{
			throw new InvalidArgumentException('A session key is a non-empty string.');
		}
	}
}
