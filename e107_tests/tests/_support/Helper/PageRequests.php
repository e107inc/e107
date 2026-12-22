<?php

namespace Helper;

use Codeception\Module;
use Facebook\WebDriver\Exception\WebDriverException;
use Test\Poll;

/**
 * Follows what the current window requests: the XMLHttpRequests its scripts open, and the page a submit loads.
 */
class PageRequests extends Module
{
	/**
	 * Runs $script in the current window until it returns something truthy, through any page load under way; waitForJS() fails outright on a poll that lands while the old page unloads.
	 *
	 * @param string    $script  returns a truthy value once whatever is awaited has happened
	 * @param int|float $timeout seconds
	 * @return mixed the first truthy value $script returned, or false once the deadline passed
	 */
	public function grabJSAcrossPageLoad($script, $timeout)
	{
		$browser = $this->getModule('WebDriver');

		return Poll::until(function () use ($browser, $script)
		{
			try
			{
				return $browser->executeJS($script);
			}
			catch (WebDriverException $e)
			{
				return false;
			}
		}, $timeout);
	}

	/**
	 * Start recording in the current window: every address opened, and how many of those requests have ended.
	 *
	 * @return void
	 */
	public function startRecordingRequests()
	{
		$this->getModule('WebDriver')->executeJS("window.__opened = []; window.__done = 0; var open = XMLHttpRequest.prototype.open; XMLHttpRequest.prototype.open = function (method, url) { window.__opened.push(String(url)); this.addEventListener('loadend', function () { window.__done++; }); return open.apply(this, arguments); };");
	}

	/**
	 * @return string every address the current window has opened since {@see PageRequests::startRecordingRequests()}, space separated
	 */
	public function grabRequestsOpened()
	{
		return implode(' ', $this->getModule('WebDriver')->executeJS('return window.__opened;'));
	}

	/**
	 * Wait until at least $count of the requests recorded in the current window have ended.
	 *
	 * @param int $count
	 * @return void
	 */
	public function waitForRequestsEnded($count)
	{
		$this->getModule('WebDriver')->waitForJS('return window.__done >= '.(int) $count.';', 10);
	}
}
