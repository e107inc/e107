<?php
/*
 * e107 website system
 *
 * Copyright (C) e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * The passkey pages and the texts they show, and the notice shown once a password has changed; e107\User\PasskeyPages wraps each form body in the form, its hidden fields and the ceremony's options.
 * The texts are HTML, except never, which is drawn as plain text.
 *
*/

if (!defined('e107_INIT')) { exit; }


$PASSKEY_TEMPLATE['texts'] = array(
	'never'          => LAN_PASSKEY_NEVER_USED,
	'made_for'       => LAN_PASSKEY_MADE_FOR,
	'other_address'  => LAN_PASSKEY_OTHER_ADDRESS,
	'added'          => LAN_PASSKEY_ADDED,
	'renamed'        => LAN_PASSKEY_RENAMED,
	'removed'        => LAN_PASSKEY_REMOVED,
	'wrong_password' => LAN_PASSKEY_WRONG_PASSWORD,
	'name_refused'   => LAN_PASSKEY_NAME_REFUSED,
	'too_slow'       => LAN_PASSKEY_TOO_SLOW,
	'full'           => LAN_PASSKEY_FULL,
	'not_added'      => LAN_PASSKEY_NOT_ADDED,
	'not_renamed'    => LAN_PASSKEY_NOT_RENAMED,
	'not_removed'    => LAN_PASSKEY_NOT_REMOVED,
	'not_found'      => LAN_PASSKEY_NOT_FOUND,
	'form_expired'   => LAN_PASSKEY_FORM_EXPIRED,
	'last_kept'      => LAN_PASSKEY_LAST_KEPT,
	'now_asks'       => LAN_PASSKEY_NOW_ALWAYS_ASKS,
	'no_longer_asks' => LAN_PASSKEY_NO_LONGER_ASKS,
	'add_one_first'  => LAN_PASSKEY_ADD_ONE_FIRST,
	'not_switched'   => LAN_PASSKEY_NOT_SWITCHED,
);


$PASSKEY_TEMPLATE['list']['caption'] = LAN_PASSKEY_CAPTION;

$PASSKEY_TEMPLATE['list']['start'] = "
	<p>{LAN=LAN_PASSKEY_INTRO}</p>
";

$PASSKEY_TEMPLATE['list']['start_always_asks'] = "
	<p>{LAN=LAN_PASSKEY_INTRO_ALWAYS_ASKS}</p>
";

$PASSKEY_TEMPLATE['list']['unavailable'] = "
	<div class='alert alert-info'>{LAN=LAN_PASSKEY_UNAVAILABLE} {LAN=LAN_PASSKEY_STILL_REMOVE}</div>
";

$PASSKEY_TEMPLATE['list']['other_address'] = "
	<div class='alert alert-info'>{PASSKEY_OTHER_ADDRESS} {LAN=LAN_PASSKEY_STILL_REMOVE}</div>
";

$PASSKEY_TEMPLATE['list']['other_address_none'] = "
	<div class='alert alert-info'>{PASSKEY_OTHER_ADDRESS}</div>
";

$PASSKEY_TEMPLATE['list']['none'] = "
	<p>{LAN=LAN_PASSKEY_NONE}</p>
";

$PASSKEY_TEMPLATE['list']['table_start'] = "
	<table class='table table-striped passkey-list'>
		<thead>
			<tr>
				<th>{LAN=LAN_PASSKEY_COLUMN_NAME}</th>
				<th>{LAN=LAN_PASSKEY_COLUMN_ADDED}</th>
				<th>{LAN=LAN_PASSKEY_COLUMN_LAST_USED}</th>
				<th></th>
			</tr>
		</thead>
		<tbody>
";

$PASSKEY_TEMPLATE['list']['row'] = "
			<tr>
				<td>{PASSKEY_NAME}{PASSKEY_ELSEWHERE}</td>
				<td>{PASSKEY_ADDED}</td>
				<td>{PASSKEY_LAST_USED}</td>
				<td>{PASSKEY_RENAME} {PASSKEY_REMOVE}</td>
			</tr>
";

$PASSKEY_TEMPLATE['list']['elsewhere'] = "<div><small class='text-muted'>{PASSKEY_ADDRESS_NOTE}</small></div>";

$PASSKEY_TEMPLATE['list']['rename'] = "<a class='btn btn-default btn-secondary btn-sm' href='{PASSKEY_URL}'>{LAN=LAN_PASSKEY_RENAME}</a>";

$PASSKEY_TEMPLATE['list']['remove'] = "<a class='btn btn-default btn-secondary btn-sm' href='{PASSKEY_URL}'>{LAN=LAN_PASSKEY_REMOVE}</a>";

$PASSKEY_TEMPLATE['list']['kept'] = "<small class='text-muted passkey-kept'>{PASSKEY_KEPT_NOTE}</small>";

$PASSKEY_TEMPLATE['list']['table_end'] = "
		</tbody>
	</table>
";

$PASSKEY_TEMPLATE['list']['add'] = "
	<h4>{LAN=LAN_PASSKEY_ADD_HEADING}</h4>
	<div class='form-group'>
		<label for='passkey-name'>{LAN=LAN_PASSKEY_NAME_LABEL}</label>
		<input type='text' class='form-control' id='passkey-name' name='passkey_name' value='' required='required' />
		<small class='help-block form-text text-muted'>{LAN=LAN_PASSKEY_NAME_HELP}</small>
	</div>
	<div class='form-group'>
		<label for='passkey-password'>{LAN=LAN_PASSKEY_PASSWORD_LABEL}</label>
		<input type='password' class='form-control' id='passkey-password' name='passkey_password' value='' autocomplete='current-password' required='required' />
	</div>
	<button type='submit' class='btn btn-primary button'>{LAN=LAN_PASSKEY_ADD_BUTTON}</button>
";

$PASSKEY_TEMPLATE['list']['full'] = "
	<p>{LAN=LAN_PASSKEY_FULL}</p>
";

$PASSKEY_TEMPLATE['list']['unsupported'] = "
	<div class='alert alert-warning'>{LAN=LAN_PASSKEY_BROWSER_CANNOT}</div>
";

$PASSKEY_TEMPLATE['list']['always_ask'] = "
	<h4>{LAN=LAN_PASSKEY_ALWAYS_ASK_HEADING}</h4>
	<p>{LAN=LAN_PASSKEY_ALWAYS_ASK_INTRO}</p>
	<div class='alert alert-warning'>{LAN=LAN_PASSKEY_ALWAYS_ASK_WARNING}</div>
	<div class='form-group'>
		<label for='passkey-always-ask-password'>{LAN=LAN_PASSKEY_PASSWORD_LABEL}</label>
		<input type='password' class='form-control' id='passkey-always-ask-password' name='passkey_password' value='' autocomplete='current-password' required='required' />
	</div>
	<button type='submit' class='btn btn-primary button'>{LAN=LAN_PASSKEY_ALWAYS_ASK_BUTTON}</button>
	<small class='help-block form-text text-muted'>{LAN=LAN_PASSKEY_ALWAYS_ASK_SIGNS_OUT}</small>
";

$PASSKEY_TEMPLATE['list']['stop_asking'] = "
	<h4>{LAN=LAN_PASSKEY_ALWAYS_ASK_HEADING}</h4>
	<p>{LAN=LAN_PASSKEY_ALWAYS_ASKS}</p>
	<div class='form-group'>
		<label for='passkey-stop-asking-password'>{LAN=LAN_PASSKEY_PASSWORD_LABEL}</label>
		<input type='password' class='form-control' id='passkey-stop-asking-password' name='passkey_password' value='' autocomplete='current-password' required='required' />
	</div>
	<button type='submit' class='btn btn-default btn-secondary button'>{LAN=LAN_PASSKEY_STOP_ASKING_BUTTON}</button>
";


$PASSKEY_TEMPLATE['create']['caption'] = LAN_PASSKEY_CREATE_CAPTION;

$PASSKEY_TEMPLATE['create']['body'] = "
	<p>{LAN=LAN_PASSKEY_CREATE_INTRO}</p>
	<noscript><div class='alert alert-warning'>{LAN=LAN_PASSKEY_BROWSER_CANNOT}</div></noscript>
	<div class='alert alert-warning' data-passkey-unsupported='' hidden='hidden'>{LAN=LAN_PASSKEY_BROWSER_CANNOT}</div>
	<div class='alert alert-danger' data-passkey-failed='' hidden='hidden'>{LAN=LAN_PASSKEY_TRY_AGAIN}</div>
	<button type='button' class='btn btn-primary button' data-passkey-start=''>{LAN=LAN_PASSKEY_CREATE_BUTTON}</button>
	<a class='btn btn-default btn-secondary button' href='{PASSKEY_CANCEL_URL}'>{LAN=LAN_CANCEL}</a>
";


$PASSKEY_TEMPLATE['rename']['caption'] = LAN_PASSKEY_RENAME_CAPTION;

$PASSKEY_TEMPLATE['rename']['body'] = "
	<div class='form-group'>
		<label for='passkey-name'>{LAN=LAN_PASSKEY_NAME_LABEL}</label>
		<input type='text' class='form-control' id='passkey-name' name='passkey_name' value='{PASSKEY_NAME_VALUE}' required='required' />
	</div>
	<button type='submit' class='btn btn-primary button'>{LAN=LAN_PASSKEY_SAVE_BUTTON}</button>
	<a class='btn btn-default btn-secondary button' href='{PASSKEY_CANCEL_URL}'>{LAN=LAN_CANCEL}</a>
";


$PASSKEY_TEMPLATE['remove']['caption'] = LAN_PASSKEY_REMOVE_CAPTION;

$PASSKEY_TEMPLATE['remove']['body'] = "
	<p><strong>{PASSKEY_NAME}</strong></p>
	<p>{LAN=LAN_PASSKEY_REMOVE_WARNING}</p>
	<div class='form-group'>
		<label for='passkey-password'>{LAN=LAN_PASSKEY_PASSWORD_LABEL}</label>
		<input type='password' class='form-control' id='passkey-password' name='passkey_password' value='' autocomplete='current-password' required='required' />
	</div>
	<button type='submit' class='btn btn-danger button'>{LAN=LAN_PASSKEY_REMOVE_BUTTON}</button>
	<a class='btn btn-default btn-secondary button' href='{PASSKEY_CANCEL_URL}'>{LAN=LAN_CANCEL}</a>
";


$PASSKEY_TEMPLATE['signin']['caption'] = LAN_PASSKEY_SIGN_IN;

$PASSKEY_TEMPLATE['signin']['header'] = "
	<div id='login-template'>
		<div class='center'>
			{LOGO: login}
		</div>";

$PASSKEY_TEMPLATE['signin']['body'] = "
	{PASSKEY_MESSAGES}
	<p>{LAN=LAN_PASSKEY_SIGNIN_INTRO}</p>
	<noscript><div class='alert alert-warning'>{LAN=LAN_PASSKEY_BROWSER_CANNOT}</div></noscript>
	<div class='alert alert-warning' data-passkey-unsupported='' hidden='hidden'>{LAN=LAN_PASSKEY_BROWSER_CANNOT}</div>
	<div class='alert alert-danger' data-passkey-failed='' hidden='hidden'>{LAN=LAN_PASSKEY_SIGNIN_TRY_AGAIN}</div>
	<button type='button' class='btn btn-primary btn-block w-100 button' data-passkey-start=''>{LAN=LAN_PASSKEY_SIGN_IN}</button>
	<a class='btn btn-default btn-secondary btn-block w-100 mt-2 button' href='{PASSKEY_LOGIN_URL}'>{LAN=LAN_PASSKEY_SIGNIN_WITH_PASSWORD}</a>
";

$PASSKEY_TEMPLATE['signin']['footer'] = "
	</div>";


$PASSKEY_TEMPLATE['password_changed'] = array(
	'one'           => LAN_PASSKEY_PASSWORD_CHANGED_ONE,
	'many'          => LAN_PASSKEY_PASSWORD_CHANGED_MANY,
	'required_one'  => LAN_PASSKEY_PASSWORD_CHANGED_REQUIRED_ONE,
	'required_many' => LAN_PASSKEY_PASSWORD_CHANGED_REQUIRED_MANY,
	'link'          => LAN_PASSKEY_MANAGE,
	'wrapper'       => "<div class='passkey-password-notice'>{---}</div>",
);
