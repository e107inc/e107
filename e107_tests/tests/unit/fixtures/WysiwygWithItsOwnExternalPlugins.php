<?php

/**
 * {@see wysiwyg} as a third-party subclass that names its own external plugins.
 *
 * wysiwyg_class.php must already be loaded when this file is included.
 */
class WysiwygWithItsOwnExternalPlugins extends wysiwyg
{
	/** @var mixed */
	public $externalPlugins;

	/** @var array what {@see WysiwygWithItsOwnExternalPlugins::getExternalPlugins()} was called with, call by call */
	public $asked = array();

	public function getExternalPlugins($data)
	{
		$this->asked[] = $data;

		return $this->externalPlugins;
	}
}
