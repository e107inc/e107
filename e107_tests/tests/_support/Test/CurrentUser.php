<?php

namespace Test;

/**
 * The current user replaced for the length of one test; keep this in PHP 5.6 syntax.
 */
trait CurrentUser
{
	/**
	 * Makes the given model the current user for one test; call what it returns in a finally block.
	 *
	 * @param \e_user_model $user who {@see \e107::getUser()} returns until the restore runs
	 * @return callable puts back the current user it replaced
	 */
	protected function withCurrentUser(\e_user_model $user)
	{
		$saved = \e107::getRegistry('core/e107/current_user');
		\e107::setRegistry('core/e107/current_user', $user);

		return static function () use ($saved)
		{
			\e107::setRegistry('core/e107/current_user', $saved);
		};
	}
}
