<?php

namespace Test;

/**
 * The shared renderer's style put back after a test renders a layout or includes a page script; keep this in PHP 5.6 syntax.
 */
trait RenderStyle
{
	/**
	 * Keeps the style of the renderer {@see \e107::getRender()} shares, for a test that requires page scripts in its own scope; call what it returns in a finally block or _after().
	 *
	 * @return callable puts back the style the renderer held, null included
	 */
	protected function keepRenderStyle()
	{
		$renderer = \e107::getRender();
		$held = $renderer->eSetStyle;

		return static function () use ($renderer, $held)
		{
			$renderer->eSetStyle = $held;
		};
	}

	/**
	 * Runs $render, which renders a layout or includes a page script, and returns what it printed, with the style of the renderer {@see \e107::getRender()} shares put back as it was.
	 *
	 * @param callable $render
	 * @return string
	 */
	protected function renderKeepingStyle(callable $render)
	{
		$restoreStyle = $this->keepRenderStyle();
		ob_start();

		try
		{
			$render();
		}
		finally
		{
			$printed = ob_get_clean();
			$restoreStyle();
		}

		return $printed;
	}

	/**
	 * Includes a page script for the classes it declares, once per process as require_once does, discarding both the page it prints and the render style its layout sets.
	 *
	 * @param string $file
	 * @return void
	 */
	protected function loadPageScript($file)
	{
		$this->renderKeepingStyle(function () use ($file)
		{
			require_once($file);
		});
	}
}
