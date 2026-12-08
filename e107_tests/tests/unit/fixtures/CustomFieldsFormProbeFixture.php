<?php

/**
 * Probe form that uses {@see \e107\Admin\CustomFieldsForm} with the services a test hands it.
 *
 * e_HANDLER.'admin_ui.php' must already be loaded when this file is included;
 * see AdminUiSearchfieldProbeFixture for why the fixture lives in its own file.
 */
class CustomFieldsFormProbeFixture extends e_admin_ui
{
	use \e107\Admin\CustomFieldsForm;

	/**
	 * @param e_customfields $fields
	 * @param e_jsmanager $js
	 */
	public function __construct(e_customfields $fields, e_jsmanager $js)
	{
		$this->useCustomFields($fields, $js, new e_ajax());
	}

	/**
	 * @param string|array|null $definitions a group's fields as stored
	 * @return void
	 */
	public function show($definitions)
	{
		$this->showCustomFields('probe_fields', $definitions);
	}
}

/**
 * Collects the inline CSS rules it is given, in place of the page's js manager.
 */
class CustomFieldsFormStylesStub extends e_jsmanager
{
	/** @var string[] */
	public $rules = array();

	public function __construct()
	{
	}

	/**
	 * @param string $css_content
	 * @param string $media
	 * @return $this
	 */
	public function inlineCSS($css_content, $media = 'all')
	{
		$this->rules[] = $css_content;

		return $this;
	}
}
