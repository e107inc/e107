<?php

namespace Helper;

use Codeception\Module;

/**
 * The jQuery effects running in the current window, such as a slide that moves what a test is about to click.
 */
class JQueryEffects extends Module
{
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
