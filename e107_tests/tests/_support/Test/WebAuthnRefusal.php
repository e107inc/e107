<?php
namespace Test;

use e107\WebAuthn\VerificationException;
use LogicException;

/**
 * Names the rule that refused a WebAuthn call, and checks that the refusal carries its token and nothing else.
 */
final class WebAuthnRefusal
{
	/**
	 * @param callable $call
	 * @return string the reason token, or 'accepted' when nothing refused
	 */
	public static function of($call)
	{
		try
		{
			call_user_func($call);
		}
		catch(VerificationException $refused)
		{
			if($refused->getMessage() !== $refused->getReason() || preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $refused->getReason()) !== 1)
			{
				throw new LogicException('A refusal carried more than a fixed token.');
			}

			return $refused->getReason();
		}

		return 'accepted';
	}
}
