<?php

/**
 * Guards the helpers that put back the shared renderer's style after a test renders a layout or includes a page script.
 */
class RenderStyleTest extends \Codeception\Test\Unit
{
	use \Test\RenderStyle;

	/** @var string|null */
	private $heldStyle;

	protected function _before()
	{
		$this->heldStyle = e107::getRender()->eSetStyle;
		e107::getRender()->eSetStyle = null;
	}

	protected function _after()
	{
		e107::getRender()->eSetStyle = $this->heldStyle;
	}

	/**
	 * A layout rendered through the helper hands back what it printed and leaves the style as it was found, null included.
	 */
	public function testALayoutLeavesNoStyleBehind()
	{
		$printed = $this->renderKeepingStyle(function ()
		{
			echo e107::getParser()->parseTemplate('{SETSTYLE=default}<p>the layout</p>', true);

			$this->assertSame('default', e107::getRender()->getStyle(),
				'Nothing below measures a restore unless the layout sets a style.');
		});

		$this->assertSame('<p>the layout</p>', $printed);
		$this->assertNull(e107::getRender()->getStyle(),
			'e_render::setStyle() casts to string, so a renderer that held no style gets it back only through the property.');
	}

	/**
	 * A page script loaded for its classes leaves behind neither the page it prints nor the style its layout sets.
	 */
	public function testAPageScriptLoadsForItsClassesAlone()
	{
		ob_start();
		$this->loadPageScript(__DIR__.'/fixtures/PageScriptFixture.php');
		$printed = ob_get_clean();

		$this->assertSame('default', PageScriptFixture::$styleSet,
			'Nothing below measures a restore unless the page sets a style.');
		$this->assertSame('', $printed);
		$this->assertNull(e107::getRender()->getStyle());
	}
}
