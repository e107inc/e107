<?php

/**
 * A form with a method column that is changed in place as a text.
 *
 * e_HANDLER.'form_handler.php' must already be loaded when this file is included.
 */
class InlineMethodFormProbeFixture extends e_form
{
	/** @var e_admin_controller|null */
	public $controller;

	public function getController()
	{
		return $this->controller;
	}

	public function town($value, $mode)
	{
		return $mode === 'inline' ? array('inlineType' => 'text') : $value;
	}
}
