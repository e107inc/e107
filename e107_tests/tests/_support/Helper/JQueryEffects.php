<?php

namespace Helper;

use Codeception\Module;
use Codeception\TestInterface;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;

/**
 * The jQuery effects in the browser's pages: switched off, so each one ends inside the call that starts it, and waited out before a click.
 */
class JQueryEffects extends Module
{
	/** Runs before a page's own scripts in the tab the test began in, not in a tab or window it opens, and acts on each jQuery the page assigns to window.jQuery: its effects off, and Bootstrap 3's transitions, which read jQuery.support.transition. */
	const EFFECTS_OFF = '(function () {
		var held;
		Object.defineProperty(window, "jQuery", {
			configurable: true,
			enumerable: true,
			get: function () { return held; },
			set: function (value) {
				held = value;
				if (value && value.fx) {
					value.fx.off = true;
					Object.defineProperty(value.support, "transition", {
						configurable: true,
						get: function () { return false; },
						set: function () {}
					});
				}
			}
		});
	})();';

	/** @var string|null the browser session whose pages already run {@see JQueryEffects::EFFECTS_OFF} */
	private $session;

	public function _before(TestInterface $test)
	{
		$browser = $this->getModule('WebDriver')->webDriver;

		if ($browser->getSessionID() === $this->session)
		{
			return;
		}

		(new ChromeDevToolsDriver($browser))->execute('Page.addScriptToEvaluateOnNewDocument', array('source' => self::EFFECTS_OFF));
		$this->session = $browser->getSessionID();
	}

	/**
	 * Wait until no effect is running or queued on $selector, so a click or a look meets it at rest rather than mid-slide.
	 *
	 * @param string $selector selects one element, already in the page
	 * @param int    $timeout  seconds
	 * @return void
	 */
	public function waitForEffectsEnded($selector, $timeout)
	{
		$selector = json_encode($selector);

		$this->getModule('WebDriver')->waitForJS('return jQuery('.$selector.').queue().length === 0 && !jQuery('.$selector.').is(":animated");', $timeout);
	}
}
