<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

namespace Test;

/**
 * Redirects recorded instead of sent, for code under test that ends a request in one; keep this in PHP 5.6 syntax.
 */
trait Redirects
{
	/**
	 * Records every {@see redirection::go()} and {@see redirection::redirect()} as array(url, status); call what it returns in a finally block.
	 *
	 * @param array $redirects filled as the code under test redirects
	 * @return callable puts the redirection singleton back as it was found
	 */
	protected function withRedirectsRecorded(array &$redirects)
	{
		$redirection = \e107::getRedirect();
		$record = function ($url = '', $replace = true, $status = null) use (&$redirects)
		{
			$redirects[] = array($url, $status);
		};

		\e107::setRegistry('core/e107/singleton/redirection', $this->make('redirection', array('go' => $record, 'redirect' => $record)));

		return static function () use ($redirection)
		{
			\e107::setRegistry('core/e107/singleton/redirection', $redirection);
		};
	}
}
