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

use InvalidArgumentException;

/**
 * What a page needs to ask the browser for a passkey.
 */
final class Ceremony
{
	/** @var array<string, mixed> */
	private $options;

	/** @var string */
	private $ticket;

	/**
	 * @internal {@see Passkeys} begins ceremonies.
	 * @param array<string, mixed> $options
	 * @param string $ticket
	 */
	public function __construct(array $options, $ticket)
	{
		if(!is_string($ticket) || $ticket === '')
		{
			throw new InvalidArgumentException('A ticket is a non-empty string.');
		}

		$this->options = $options;
		$this->ticket = $ticket;
	}

	/**
	 * Those for adding a passkey hold the member's own display name: escape the encoded JSON for wherever the page puts it.
	 *
	 * @return array<string, mixed> the options for the browser, ready for json_encode(), in the shape of WebAuthn's PublicKeyCredentialCreationOptionsJSON, or its PublicKeyCredentialRequestOptionsJSON for signing in
	 */
	public function getOptions()
	{
		return $this->options;
	}

	/**
	 * @return string opaque text the page sends back with the browser's answer
	 */
	public function getTicket()
	{
		return $this->ticket;
	}
}
