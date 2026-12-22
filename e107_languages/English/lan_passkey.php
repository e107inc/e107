<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 */

return [
	'LAN_PASSKEY_MAIL_ADDED_SUBJECT'   => "A passkey was added to your account",
	'LAN_PASSKEY_MAIL_ADDED_BODY'      => "On [z], a passkey named [x] was added to your account at [y].",
	'LAN_PASSKEY_MAIL_REMOVED_SUBJECT' => "A passkey was removed from your account",
	'LAN_PASSKEY_MAIL_REMOVED_BODY'    => "On [z], a passkey named [x] was removed from your account at [y].",
	'LAN_PASSKEY_MAIL_NOT_YOU'         => "If this was not you, change your password, review your passkeys and tell the site's administrators.",

	'LAN_PASSKEY_MAIL_REMOVED_BY_ADMIN_SUBJECT' => "An administrator removed passkeys from your account",
	'LAN_PASSKEY_MAIL_REMOVED_BY_ADMIN_BODY'    => "On [z], an administrator removed passkeys from your account at [y].",
	'LAN_PASSKEY_MAIL_REMOVED_BY_ADMIN_CLOSING' => "If you did not ask for this, change your password and tell the site's administrators.",

	'LAN_PASSKEY_MAIL_REQUIRED_SUBJECT'     => "Your account now always asks for a passkey",
	'LAN_PASSKEY_MAIL_REQUIRED_BODY'        => "On [z], your account at [y] was set to always ask for a passkey. Your password alone no longer signs you in.",
	'LAN_PASSKEY_MAIL_REQUIRED_CLOSING'     => "If this was not you, tell the site's administrators: they can remove the passkeys on your account so that your password signs you in again.",
	'LAN_PASSKEY_MAIL_NOT_REQUIRED_SUBJECT' => "Your account no longer always asks for a passkey",
	'LAN_PASSKEY_MAIL_NOT_REQUIRED_BODY'    => "On [z], your account at [y] was set to stop always asking for a passkey. Your password signs you in again.",

	'LAN_PASSKEY_CAPTION'              => "Passkeys",
	'LAN_PASSKEY_INTRO'                => "A passkey lets you sign in with your fingerprint, your face or your device's PIN instead of typing your password. Your password keeps working.",
	'LAN_PASSKEY_INTRO_ALWAYS_ASKS'    => "A passkey lets you sign in with your fingerprint, your face or your device's PIN instead of typing your password.",
	'LAN_PASSKEY_NONE'                 => "You have no passkeys yet.",
	'LAN_PASSKEY_NONE_YET'             => "None yet",
	'LAN_PASSKEY_MANAGE'               => "Manage passkeys",
	'LAN_PASSKEY_COLUMN_NAME'          => "Name",
	'LAN_PASSKEY_COLUMN_ADDED'         => "Added",
	'LAN_PASSKEY_COLUMN_LAST_USED'     => "Last used",
	'LAN_PASSKEY_NEVER_USED'           => "Never",
	'LAN_PASSKEY_MADE_FOR'             => "Made for [x]. It does not work at this address.",
	'LAN_PASSKEY_UNAVAILABLE'          => "This site cannot use passkeys at the moment.",
	'LAN_PASSKEY_OTHER_ADDRESS'        => "Passkeys on this site work at [x].",
	'LAN_PASSKEY_STILL_REMOVE'         => "You can still remove the ones you have.",
	'LAN_PASSKEY_RENAME'               => "Rename",
	'LAN_PASSKEY_REMOVE'               => "Remove",
	'LAN_PASSKEY_ADD_HEADING'          => "Add a passkey",
	'LAN_PASSKEY_NAME_LABEL'           => "Name",
	'LAN_PASSKEY_NAME_HELP'            => "Something that tells your passkeys apart, such as the device it is on.",
	'LAN_PASSKEY_PASSWORD_LABEL'       => "Current password",
	'LAN_PASSKEY_ADD_BUTTON'           => "Add a passkey",
	'LAN_PASSKEY_FULL'                 => "You have as many passkeys as an account can have. Remove one to add another.",

	'LAN_PASSKEY_ALWAYS_ASK_HEADING'   => "Always ask for a passkey",
	'LAN_PASSKEY_ALWAYS_ASK_INTRO'     => "Once this is on, you sign in with one of your passkeys every time. Your password alone no longer signs you in.",
	'LAN_PASSKEY_ALWAYS_ASK_WARNING'   => "If you lose every one of your passkeys, you cannot sign in until an administrator of this site removes them, which also switches this off. If you are this site's only main administrator, your passkeys would have to be removed in the database. So that losing one device does not lose them all, add a passkey on a second device first.",
	'LAN_PASSKEY_ALWAYS_ASK_SIGNS_OUT' => "Switching it on signs you out everywhere else.",
	'LAN_PASSKEY_ALWAYS_ASK_BUTTON'    => "Always ask for a passkey",
	'LAN_PASSKEY_ALWAYS_ASKS'          => "Your account always asks for a passkey. Your password alone does not sign you in.",
	'LAN_PASSKEY_STOP_ASKING_BUTTON'   => "Stop always asking",
	'LAN_PASSKEY_LAST_KEPT'            => "Your account always asks for a passkey and this is its last one for this site, so it cannot be removed. Add another passkey first, or stop always asking.",

	'LAN_PASSKEY_CREATE_CAPTION'       => "Add a passkey",
	'LAN_PASSKEY_CREATE_INTRO'         => "Your browser will ask you to create the passkey. Follow its steps.",
	'LAN_PASSKEY_CREATE_BUTTON'        => "Create passkey",
	'LAN_PASSKEY_BROWSER_CANNOT'       => "This browser cannot use passkeys.",
	'LAN_PASSKEY_TRY_AGAIN'            => "No passkey was created. Try again.",

	'LAN_PASSKEY_RENAME_CAPTION'       => "Rename a passkey",
	'LAN_PASSKEY_SAVE_BUTTON'          => "Save",

	'LAN_PASSKEY_REMOVE_CAPTION'       => "Remove a passkey",
	'LAN_PASSKEY_REMOVE_WARNING'       => "You will no longer be able to sign in with it. Removing it here does not delete it from your device or password manager. You will be signed out everywhere else.",
	'LAN_PASSKEY_REMOVE_BUTTON'        => "Remove",

	'LAN_PASSKEY_ADDED'                => "Passkey [x] added.",
	'LAN_PASSKEY_RENAMED'              => "Passkey renamed.",
	'LAN_PASSKEY_REMOVED'              => "Passkey [x] removed.",
	'LAN_PASSKEY_WRONG_PASSWORD'       => "That is not your current password.",
	'LAN_PASSKEY_NAME_REFUSED'         => "Give the passkey a name of up to 100 characters.",
	'LAN_PASSKEY_TOO_SLOW'             => "That took too long. Start again.",
	'LAN_PASSKEY_NOT_ADDED'            => "The passkey could not be added. Try again.",
	'LAN_PASSKEY_NOT_RENAMED'          => "The passkey could not be renamed.",
	'LAN_PASSKEY_NOT_REMOVED'          => "The passkey could not be removed. Try again.",
	'LAN_PASSKEY_NOT_FOUND'            => "That passkey is not on your account.",
	'LAN_PASSKEY_FORM_EXPIRED'         => "The form has expired. Try again.",
	'LAN_PASSKEY_NOW_ALWAYS_ASKS'      => "Your account now always asks for a passkey.",
	'LAN_PASSKEY_NO_LONGER_ASKS'       => "Your account no longer always asks for a passkey.",
	'LAN_PASSKEY_ADD_ONE_FIRST'        => "Add a passkey for this site first.",
	'LAN_PASSKEY_NOT_SWITCHED'         => "The setting could not be changed. Try again.",

	'LAN_PASSKEY_SIGN_IN'              => "Sign in with a passkey",
	'LAN_PASSKEY_SIGNIN_INTRO'         => "Your browser asks for your passkey when you sign in. Follow its steps.",
	'LAN_PASSKEY_SIGNIN_TRY_AGAIN'     => "That did not work. Try again.",
	'LAN_PASSKEY_SIGNIN_WITH_PASSWORD' => "Sign in with your password",

	'LAN_PASSKEY_PASSWORD_CHANGED_ONE'  => "Your account also has a passkey. If you changed your password because someone else may have got in, review it: [y]",
	'LAN_PASSKEY_PASSWORD_CHANGED_MANY' => "Your account also has [x] passkeys. If you changed your password because someone else may have got in, review them: [y]",
	'LAN_PASSKEY_PASSWORD_CHANGED_REQUIRED_ONE'  => "Your account also has a passkey and always asks for it: your new password alone does not sign you in. If you changed your password because someone else may have got in, review it: [y]",
	'LAN_PASSKEY_PASSWORD_CHANGED_REQUIRED_MANY' => "Your account also has [x] passkeys, and it always asks for one of them: your new password alone does not sign you in. If you changed your password because someone else may have got in, review them: [y]",
];
