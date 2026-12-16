/**
 * Send an action over AJAX. A wrapper around jQuery.ajax. In future, all consumers can be reviewed to simplify some of the options, where there is historical cruft.
 * N.B. ahoi_iframe_modal() below uses the AJAX URL for the iframe's src attribute
 *
 * @param {string}   action   - the action to send
 * @param {*}        data     - data to send
 * @param {Function} callback - if specified, will be called with the results
 * @param {object}   options  -further options. Relevant properties include:
 * - [json_parse=true] - whether to JSON parse the results
 * - [alert_on_error=true] - whether to show an alert box if there was a problem (otherwise, suppress it)
 * - [action='ahoi_ajax'] - what to send as the action parameter on the AJAX request (N.B. action parameter to this function goes as the 'subaction' parameter on the AJAX request)
 * - [nonce=ahoi_credentialtest_nonce] - the nonce value to send.
 * - [nonce_key='nonce'] - the key value for the nonce field
 * - [timeout=null] - set a timeout after this number of seconds (or if null, none is set)
 * - [async=true] - control whether the request is asynchronous (almost always wanted) or blocking (would need to have a specific reason)
 * - [type='POST'] - GET or POST
 */
function ahoi_send_command(action, data, callback, options) {
	
	default_options = {
		json_parse: true,
		alert_on_error: true,
		action: 'ahoi_ajax',
		nonce: ahoi_credentialtest_nonce,
		nonce_key: 'nonce',
		timeout: null,
		async: true,
		type: 'POST'
	}
	
	if ('undefined' === typeof options) options = {};

	for (var opt in default_options) {
		if (!options.hasOwnProperty(opt)) { options[opt] = default_options[opt]; }
	}
	
	var ajax_data = {
		action: options.action,
		subaction: action,
	};
	
	ajax_data[options.nonce_key] = options.nonce;
	
	// TODO: Once all calls are routed through here, change the listener in admin.php to always take the data from the 'data' attribute, instead of in the naked $_POST/$_GET
	if (typeof data == 'object') {
		for (var attrname in data) { ajax_data[attrname] = data[attrname]; }
	} else {
		ajax_data.action_data = data;
	}
	
	var ajax_opts = {
		type: options.type,
		url: ajaxurl,
		data: ajax_data,
		success: function(response, status) {
			if (options.json_parse) {
				try {
					var resp = ahoi_parse_json(response);
				} catch (e) {
					if ('function' == typeof options.error_callback) {
						return options.error_callback(response, e, 502, resp);
					} else {
						console.log(e);
						console.log(response);
						if (options.alert_on_error) {
							if ('string' === typeof response && response.match(/security\scheck\s?/i)) response += ' (' + ahoilion.expired_tokens + ' ' + ahoilion.reload_page + ')';
							alert(ahoilion.unexpectedresponse+' '+response);
						}
						return;
					}
				}
				if (resp.hasOwnProperty('fatal_error')) {
					if ('function' == typeof options.error_callback) {
						// 500 is internal server error code
						return options.error_callback(response, status, 500, resp);
					} else {
						console.error(resp.fatal_error_message);
						if (options.alert_on_error) { alert(resp.fatal_error_message); }
						return false;
					}
				}
				if ('function' == typeof callback) callback(resp, status, response);
			} else {
				if ('function' == typeof callback) callback(response, status);
			}
		},
		error: function(response, status, error_code) {
			if ('function' == typeof options.error_callback) {
				options.error_callback(response, status, error_code);
			} else {
				console.log("ahoi_send_command: error: "+status+" ("+error_code+")");
				console.log(response);
			}
		},
		dataType: 'text',
		async: options.async
	};
	
	if (null != options.timeout) { ajax_opts.timeout = options.timeout; }
	
	jQuery.ajax(ajax_opts);
	
}

/**
 * Opens the dialog box for confirmation of whether to delete a backup, plus options if relevant
 *
 * @param {string}  key        - The UNIX timestamp of the backup
 * @param {string}  nonce      - The backup job ID
 * @param {boolean} showremote - Whether or not to show the "also delete from remote storage?" checkbox
 */
function ahoi_delete(key, nonce, showremote) {
	jQuery('#ahoi_delete_timestamp').val(key);
	jQuery('#ahoi_delete_nonce').val(nonce);
	if (showremote) {
		jQuery('#ahoi-delete-remote-section, #ahoi_delete_remote').prop('disabled', false).show();
	} else {
		jQuery('#ahoi-delete-remote-section, #ahoi_delete_remote').hide().attr('disabled','disabled');
	}
	if (key.indexOf(',') > -1) {
		jQuery('#ahoi_delete_question_singular').hide();
		jQuery('#ahoi_delete_question_plural').show();
	} else {
		jQuery('#ahoi_delete_question_plural').hide();
		jQuery('#ahoi_delete_question_singular').show();
	}
	jQuery('#ahoi-delete-modal').dialog('open');
}

/**
 * Check how many cron jobs are overdue, and display a message if it is several (as determined by the back-end)
 */
function ahoi_check_overduecrons() {
	ahoi_send_command('check_overdue_crons', null, function(response) {
		if (response && response.hasOwnProperty('m') && Array.isArray(response.m)) {
			for (var i in response.m) {
				jQuery('#ahoi-insert-admin-warning').append(response.m[i]);
			}
		}
	}, { alert_on_error: false });
}

function backupnow_whichfiles_checked(onlythesefileentities){
	jQuery('#backupnow_includefiles_moreoptions input[type="checkbox"]').each(function(index) {
		if (!jQuery(this).is(':checked')) { return; }
		var name = jQuery(this).attr('name');
		if (name.substring(0, 16) != 'updraft_include_') { return; }
		var entity = name.substring(16);
		if (onlythesefileentities != '') { onlythesefileentities += ','; }
		onlythesefileentities += entity;
	});
// console.log(onlythesefileentities);
	return onlythesefileentities;
}

function ahoi_deleteallselected() {
	var howmany = 0;
	var remote_exists = 0;
	var key_all = '';
	var nonce_all = '';
	var remote_all = 0;
	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row.backuprowselected').each(function(index) {
		howmany++;
		var nonce = jQuery(this).data('nonce');
		if (nonce_all) { nonce_all += ','; }
		nonce_all += nonce;
		var key = jQuery(this).data('key');
		if (key_all) { key_all += ','; }
		key_all += key;
		var has_remote = jQuery(this).find('.ahoibackups-remove').data('hasremote');
		if (has_remote) remote_all++;
	});
	ahoi_delete(key_all, nonce_all, remote_all);
}

function ahoi_restore_setoptions(entities) {
	var howmany = 0;
	jQuery('input[name="ahoi_restore[]"]').each(function(x,y) {
		var entity = jQuery(y).val();
		var epat = '\/'+entity+'=([0-9,]+)';
		var eregex = new RegExp(epat);
		var ematch = entities.match(eregex);
		if (ematch) {
			jQuery(y).prop('disabled', false).data('howmany', ematch[1]).parent().show();
			howmany++;
			if ('db' == entity) { howmany += 4.5;}
			if (jQuery(y).is(':checked')) {
				// This element may or may not exist. The purpose of explicitly calling show() is that Firefox, when reloading (including via forwards/backwards navigation) will remember checkbox states, but not which DOM elements were showing/hidden - which can result in some being hidden when they should be shown, and the user not seeing the options that are/are not checked.
				jQuery('#ahoi_restorer_'+entity+'options').show();
			}
		} else {
			jQuery(y).attr('disabled','disabled').parent().hide();
		}
	});
	jQuery('#ahoi_restore_db').trigger('change');
	var dmatch = entities.match(/meta_foreign=([12])/);
	if (dmatch) {
		jQuery('#ahoi_restore_meta_foreign').val(dmatch[1]);
	} else {
		jQuery('#ahoi_restore_meta_foreign').val('0');
	}
}

/**
 * Open the 'Backup Now' dialog box
 */
function ahoi_backup_dialog_open() {
	jQuery('#backupnow_includefiles_moreoptions').hide();
	if (!ahoi_settings_form_changed || window.confirm(ahoilion.unsavedsettingsbackup)) {
		jQuery('#backupnow_label').val('');
		jQuery('#backupnow_includedb, #backupnow_includefiles').prop('checked', true);
		jQuery('#ahoi-backupnow-modal').dialog('open');
	}
}

var onlythesefileentities = backupnow_whichfiles_checked('');
if ('' == onlythesefileentities) {
	jQuery("#backupnow_includefiles_moreoptions").show();
} else {
	jQuery("#backupnow_includefiles_moreoptions").hide();
}

var ahoi_restore_stage = 1;
var lastlog_lastmessage = "";
var lastlog_lastdata = "";
var lastlog_jobs = "";
// var lastlog_sdata = { action: 'ahoi_ajax', subaction: 'lastlog' };
var ahoi_activejobs_nextupdate = (new Date).getTime() + 1000;
// Bits: main tab displayed (1); restore dialog open (uses downloader) (2); tab not visible (4)
var ahoi_page_is_visible = 1;
var ahoi_console_focussed_tab = ahoilion.tab;
var php_max_input_vars = 0;
var skipped_db_scan = 0;

var ahoi_settings_form_changed = false;

window.onbeforeunload = function(e) {
	if (ahoi_settings_form_changed) return ahoilion.unsavedsettings;
}

/**
 * N.B. This function works on both the UD settings page and elsewhere
 *
 * @param {boolean} firstload Check if this is first load
 */
function ahoi_check_page_visibility(firstload) {
	if ('hidden' == document["visibilityState"]) {
		ahoi_page_is_visible = 0;
	} else {
		ahoi_page_is_visible = 1;
		if (1 !== firstload) {
			if (jQuery('#ahoi-navtab-backups-content').length) {
				ahoi_activejobs_update(true);
			}
		}
	};
}

// See http://caniuse.com/#feat=pagevisibility for compatibility (we don't bother with prefixes)
if (typeof document.hidden !== "undefined") {
	document.addEventListener('visibilitychange', function() {
ahoi_check_page_visibility(0);}, false);
}

ahoi_check_page_visibility(1);

var ahoi_poplog_log_nonce;
var ahoi_poplog_log_pointer = 0;
var ahoi_poplog_lastscroll = -1;
var ahoi_last_forced_jobid = -1;
var ahoi_last_forced_resumption = -1;
var ahoi_last_forced_when = -1;

var ahoi_backupnow_nonce = '';
var ahoi_activejobslist_backupnownonce_only = 0;
var ahoi_activejobs_update_timer;
var ahoi_aborted_jobs = [];

// Manage backups table selection
var ahoi_backups_selection = {};

// @codingStandardsIgnoreStart - to keep the doc blocks, as they're considered block comments by phpcs
(function($) {
	/**
	 * Toggle row seletion
	 *
	 * @param {HTMLDomElement|jQuery} el - row element
	 */
	ahoi_backups_selection.toggle = function(el) {
		var $el = $(el);
		if ($el.is('.backuprowselected')) {
			this.deselect(el);
		} else {
			this.select(el);
		}
	};

	/**
	 * Select row
	 *
	 * @param {HTMLDomElement|jQuery} el - row element
	 */
	ahoi_backups_selection.select = function(el) {
		$(el).addClass('backuprowselected');
		$(el).find('.backup-select input').prop('checked', true);
		this.checkSelectionStatus();
	};

	/**
	 * Deselect row
	 *
	 * @param {HTMLDomElement|jQuery} el - row element
	 */
	ahoi_backups_selection.deselect = function(el) {
		$(el).removeClass('backuprowselected');
		$(el).find('.backup-select input').prop('checked', false);
		this.checkSelectionStatus();
	};

	/**
	 * Select all rows
	 */
	ahoi_backups_selection.selectAll = function() {
		$('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').each(function(index, el) {
			ahoi_backups_selection.select(el);
		})
	};

	/**
	 * Deselect all rows
	 */
	ahoi_backups_selection.deselectAll = function() {
		$('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').each(function(index, el) {
			ahoi_backups_selection.deselect(el);
		})
	};

	/**
	 * Actions after a row selection/deselection
	 */
	ahoi_backups_selection.checkSelectionStatus = function() {
		var num_rows = $('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').length;
		var num_selected = $('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row.backuprowselected').length;
		// toggles actions upon seleted items
		if (num_selected > 0) {
			$('#ahoi_massactions').addClass('active');
			$('.js--deselect-all-backups, .js--delete-selected-backups').prop('disabled', false);
		} else {
			$('#ahoi_massactions').removeClass('active');
			$('.js--deselect-all-backups, .js--delete-selected-backups').prop('disabled', true);
		}
		// if all rows are selected, check the headind's checkbox
		if (num_rows === num_selected) {
			$('#cb-select-all').prop('checked', true);
		} else {
			$('#cb-select-all').prop('checked', false);
		}
		// if no backups, hide massaction
		if (!num_rows) {
			$('#ahoi_massactions').hide();
		} else {
			$('#ahoi_massactions').show();
		}
	}

	/**
	 * Multiple range selection
	 *
	 * @param {HTMLDomElement|jQuery} el - row element
	 */
	ahoi_backups_selection.selectAllInBetween = function(el) {
		var idx_start = this.firstMultipleSelectionIndex, idx_end = el.rowIndex-1;
		if (this.firstMultipleSelectionIndex > el.rowIndex-1) {
			idx_start = el.rowIndex-1; idx_end = this.firstMultipleSelectionIndex;
		}
		for (var i=idx_start; i<=idx_end; i++) {
			this.select($('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').eq(i));
		}
	}

	/**
	 * Multiple range selection event handler that gets executed when hovering the mouse over the row of existing backups. This function highlights the rows with color
	 */
	ahoi_backups_selection.highlight_backup_rows = function() {
		if ("undefined" === typeof ahoi_backups_selection.firstMultipleSelectionIndex) return;
		if (!$(this).hasClass('range-selection') && !$(this).hasClass('backuprowselected')) $(this).addClass('range-selection');
		$(this).siblings().removeClass('range-selection');
		if (ahoi_backups_selection.firstMultipleSelectionIndex+1 > this.rowIndex) {
			$(this).nextUntil('.ahoi_existing_backups_row.range-selection-start').addClass('range-selection');
		} else if (ahoi_backups_selection.firstMultipleSelectionIndex+1 < this.rowIndex) {
			$(this).prevUntil('.ahoi_existing_backups_row.range-selection-start').addClass('range-selection');
		}
	}

	/**
	 * Multiple range selection event handler that gets executed when the user releases the ctrl+shift button, it also gets executed when the mouse pointer is moved out from the browser page
	 * This function clears all the highlighted rows and removes hover and mouseleave event handlers
	 */
	ahoi_backups_selection.unregister_highlight_mode = function() {
		if ("undefined" === typeof ahoi_backups_selection.firstMultipleSelectionIndex) return;
		delete ahoi_backups_selection.firstMultipleSelectionIndex;
		$('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').removeClass('range-selection range-selection-start');
		$('#ahoi-navtab-backups-content').off('mouseenter', '.ahoi_existing_backups .ahoi_existing_backups_row', this.highlight_backup_rows);
		$('#ahoi-navtab-backups-content').off('mouseleave', '.ahoi_existing_backups .ahoi_existing_backups_row', this.highlight_backup_rows);
		$(document).off('mouseleave', this.unregister_highlight_mode);
	}

	/**
	 * Register mouseleave and hover event handlers for highlighting purposes
	 */
	ahoi_backups_selection.register_highlight_mode = function() {
		$(document).on('mouseleave', ahoi_backups_selection.unregister_highlight_mode);
		$('#ahoi-navtab-backups-content').on('mouseenter', '.ahoi_existing_backups .ahoi_existing_backups_row', ahoi_backups_selection.highlight_backup_rows);
		$('#ahoi-navtab-backups-content').on('mouseleave', '.ahoi_existing_backups .ahoi_existing_backups_row', ahoi_backups_selection.highlight_backup_rows);
	}
})(jQuery);

function ahoi_get_downloaders() {
	var downloaders = '';
	jQuery('.ahoi_downloadstatus .ahoibackups_downloader, #ahoi_downloadstatus2 .ahoibackups_downloader, #ahoi_downloadstatus3 .ahoibackups_downloader').each(function(x,y) {
		var dat = jQuery(y).data('downloaderfor');
		if (typeof dat == 'object') {
			if (downloaders != '') { downloaders = downloaders + ':'; }
			downloaders = downloaders + dat.base + ',' + dat.nonce + ',' + dat.what + ',' + dat.index;
		}
	});
	return downloaders;
}

function ahoi_poll_get_parameters() {
	
	var gdata = {
		downloaders: ahoi_get_downloaders()
	}
	
	try {
		if (jQuery('#ahoi-poplog').dialog('isOpen')) {
			gdata.log_fetch = 1;
			gdata.log_nonce = ahoi_poplog_log_nonce;
			gdata.log_pointer = ahoi_poplog_log_pointer
		}
	} catch (err) {
		console.log(err);
	}
	
	if (ahoi_activejobslist_backupnownonce_only && typeof ahoi_backupnow_nonce !== 'undefined' && '' != ahoi_backupnow_nonce) {
		gdata.thisjobonly = ahoi_backupnow_nonce;
	}

	if (0 !== jQuery('#ahoibackups_ajax_restore_job_id').length) gdata.ahoi_credentialtest_nonce = ahoi_credentialtest_nonce;
	
	return gdata;
}

var ahoibackups_activejobs_list_fatal_error_alert = true;
function ahoi_activejobs_update(force) {
	
	var $ = jQuery;
	
	var timenow = (new Date).getTime();
	if (false == force && timenow < ahoi_activejobs_nextupdate) { return; }
	ahoi_activejobs_nextupdate = timenow + 5500;
	
	var gdata = ahoi_poll_get_parameters();

	ahoi_send_command('activejobs_list', gdata, function(resp, status, response_raw) {
		ahoi_process_status_check(resp, response_raw, gdata);
	}, {
		type: 'GET',
		error_callback: function(response, status, error_code, resp) {
			if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
				console.error(resp.fatal_error_message);
				if (true === ahoibackups_activejobs_list_fatal_error_alert) {
					ahoibackups_activejobs_list_fatal_error_alert = false;
					alert(this.alert_done + ' ' +resp.fatal_error_message);
				}
			} else {
				var msg = (status == error_code) ? error_code : error_code+" ("+status+")";
				console.error(msg);
				console.log(response);
			}
			return false;
		}
	});
}

/**
 * Shows a WordPress notice at the top of the page
 *
 * @param {string} message - the message (text)
 * @param {string} type    - 'success', 'warning', 'error' or 'info'
 */
function ahoi_show_notice(message, type) {
	var $notice = jQuery('<div class="notice is-dismissible"><p></p></div>').addClass('notice-' + type);
	$notice.find('p').text(message);
	jQuery('#ahoi-insert-admin-warning').empty().append($notice);
	// Lets WordPress add the button for dismissing
	jQuery(document).trigger('wp-updates-notice-added');
	if (window.wp && wp.a11y && wp.a11y.speak) wp.a11y.speak(message);
}

/**
 * Opens a dialog window showing the requested (or latest) log file, plus an option to download it
 *
 * @param {string} backup_nonce - the nonce of the log to display, or empty for the latest one
 */
function ahoi_popuplog(backup_nonce) {
		
		var loading_message = ahoilion.loading_log_file;
		
		if (backup_nonce) { loading_message += ' (log.'+backup_nonce+'.txt)'; }
	
		jQuery('#ahoi-poplog').dialog("option", "title", loading_message);
		jQuery('#ahoi-poplog-content').html('<em>'+loading_message+' ...</em> ');
		jQuery('#ahoi-poplog').dialog("open");
		
		ahoi_send_command('get_log', backup_nonce, function(resp) {

			ahoi_poplog_log_pointer = resp.pointer;
			ahoi_poplog_log_nonce = resp.nonce;
			
			var download_url = '?page=ahoibackups&action=downloadlog&force_download=1&ahoibackups_backup_nonce='+resp.nonce;
			
			jQuery('#ahoi-poplog-content').html(resp.log);
			
			var log_popup_buttons = {};
			log_popup_buttons[ahoilion.downloadlogfile] = function() {
 window.location.href = download_url; };
			log_popup_buttons[ahoilion.close] = function() {
 jQuery(this).dialog("close"); };
			
			// Set the dialog buttons: Download log, Close log
			jQuery('#ahoi-poplog').dialog("option", "buttons", log_popup_buttons);
			jQuery('#ahoi-poplog').dialog("option", "title", 'log.'+resp.nonce+'.txt');
			
			ahoi_poplog_lastscroll = -1;
			
		}, { type: 'GET', timeout: 60000, error_callback: function(response, status, error_code, resp) {
				if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
				console.error(resp.fatal_error_message);
				jQuery('#ahoi-poplog-content').append(resp.fatal_error_message);
				} else {
				var msg = (status == error_code) ? error_code : error_code+" ("+status+")";
				jQuery('#ahoi-poplog-content').append(msg);
				console.log(response);
				}
			}
		});
}

function ahoi_showlastbackup() {
	
	ahoi_send_command('get_fragment', 'last_backup_html', function(resp) {
		
		response = resp.output;
		
		if (lastbackup_laststatus == response) {
			setTimeout(function() {
 ahoi_showlastbackup(); }, 7000);
		} else {
			jQuery('#updraft_last_backup').html(response);
		}
		lastbackup_laststatus = response;
		
	}, { type: 'GET' });
	
}

var ahoi_historytimer = 0;
var calculated_diskspace = 0;
var ahoi_historytimer_notbefore = 0;
var ahoi_history_lastchecksum = false;

function ahoi_historytimertoggle(forceon) {
	if (!ahoi_historytimer || forceon == 1) {
		ahoi_updatehistory(0, 0);
		ahoi_historytimer = setInterval(function() {
ahoi_updatehistory(0, 0);}, 30000);
		if (!calculated_diskspace) {
			ahoibackups_diskspace();
			calculated_diskspace = 1;
		}
	} else {
		clearTimeout(ahoi_historytimer);
		ahoi_historytimer = 0;
	}
}

/**
 * Update the HTML for the 'existing backups' table; optionally, after local/remote re-scanning.
 * Nothing is returned; any update necessary is performed directly on the DOM.
 *
 * @param {Integer} rescan	     - first, re-scan the local storage (0 or 1)
 * @param {Integer} remotescan   - first, re-scan the remote storage (you must also set rescan to 1 to use this)
 * @param {Integer} debug	     - if 1, then also request debugging information and log it to the console
 * @param {Integer} backup_count - the amount of backups we want to display
 */
function ahoi_updatehistory(rescan, remotescan, debug, backup_count) {

	if ('undefined' != typeof ahoi_restore_screen && ahoi_restore_screen) return;

	if ('undefined' === typeof debug) {
		debug = jQuery('#updraft_debug_mode').is(':checked') ? 1 : 0;
	}

	var unixtime = Math.round(new Date().getTime() / 1000);
	
	if (1 == rescan || 1 == remotescan) {
		ahoi_historytimer_notbefore = unixtime + 30;
	} else {
		if (unixtime < ahoi_historytimer_notbefore && 'undefined' === typeof backup_count) {
			console.log("Update history skipped: "+unixtime.toString()+" < "+ahoi_historytimer_notbefore.toString());
			return;
		}
	}

	if ('undefined' === typeof backup_count) {
		backup_count = 0;
	}

if (rescan == 1) {
		if (remotescan == 1) {
			ahoi_history_lastchecksum = false;
			jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').html('<p><span class="spinner is-active ahoi-spinner"></span> <em>'+ahoilion.rescanningremote+'</em></p>');
		} else {
			ahoi_history_lastchecksum = false;
			jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').html('<p><span class="spinner is-active ahoi-spinner"></span> <em>'+ahoilion.rescanning+'</em></p>');
		}
	}
	
	var what_op = remotescan ? 'remotescan' : (rescan ? 'rescan' : false);
	
	var data = {
		operation: what_op,
		debug: debug,
		backup_count: backup_count,
	}
	
	ahoi_send_command('rescan', data, function(resp) {
		if (resp.hasOwnProperty('logs_exist') && resp.logs_exist) {
			// Show the "most recently modified log" link, in case it was previously hidden (if there were no logs until now)
			jQuery('#ahoi_lastlogmessagerow .ahoi-log-link').show();
		}
		
		if (resp.hasOwnProperty('web_server_disk_space')) {
			if ('' == resp.web_server_disk_space) {
				if (jQuery('#ahoi-navtab-backups-content .ahoi-server-disk-space').length) {
					jQuery('#ahoi-navtab-backups-content .ahoi-server-disk-space').slideUp('slow',  function() {
						jQuery(this).remove();
					});
				}
			} else {
				if (jQuery('#ahoi-navtab-backups-content .ahoi-server-disk-space').length) {
					jQuery('#ahoi-navtab-backups-content  .ahoi-server-disk-space').replaceWith(resp.web_server_disk_space);
				} else {
					jQuery('#ahoi-navtab-backups-content .ahoi-disk-space-actions').prepend(resp.web_server_disk_space);
				}
			}
		}

		update_backupnow_modal(resp);
		
		if (resp.n != null) { jQuery('#ahoi-existing-backups-heading').html(resp.n); }
		
		if (resp.t != null) {
			if (resp.cksum != null) {
				if (resp.cksum == ahoi_history_lastchecksum) {
					// Avoid unnecessarily refreshing the HTML if the data is the same. This helps avoid resetting the DOM (annoying when debugging), and keeps user row selections.
					return;
				}
				ahoi_history_lastchecksum = resp.cksum;
			}
			jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').html(resp.t);
			ahoi_backups_selection.checkSelectionStatus();
			if (resp.data) {
				console.log(resp.data);
			}
		}
	});
}

/**
 * This function will check if the passed in response contains content for the backup now modal that needs updating on page
 *
 * @param {array} response - an array that may contain backupnow_modal content that needs updating
 */
function update_backupnow_modal(response) {
	if (response.hasOwnProperty('modal_afterfileoptions')) {
		jQuery('.backupnow_modal_afterfileoptions').html(response.modal_afterfileoptions);
	}
}

/**
 * Exclude entities hidden input field update
 *
 * @param {string} include_entity_name - backup entity name
 */
function ahoi_exclude_entity_update(include_entity_name) {
	var exclude_entities = [];
	jQuery('#updraft_include_'+include_entity_name+'_exclude_container .ahoi_exclude_entity_wrapper .ahoi_exclude_entity_field').each(function() {
		var data_val = jQuery(this).data('val').toString().trim();
		if ('' != data_val) {
			exclude_entities.push(data_val);
		}
	});
	jQuery('#updraft_include_'+include_entity_name+'_exclude').val(exclude_entities.join(','));
}

/**
 * Check uniqueness of exclude rule in include_backup_file
 *
 * @param {string} exclude_rule - exclude rule
 * @param {string} include_backup_file - the backup file type on which the exclude_rule will be applied
 *
 * @return {boolean} true if exclude_rule is unique otherwise false
 */
function ahoi_is_unique_exclude_rule(exclude_rule, include_backup_file) {
	existing_exclude_rules_str = jQuery('#updraft_include_'+include_backup_file+'_exclude').val();
	existing_exclude_rules = existing_exclude_rules_str.split(',');
	
	if (jQuery.inArray(exclude_rule, existing_exclude_rules) > -1) {
		alert(ahoilion.duplicate_exclude_rule_error_msg)
		return false;
	} else {
		return true;
	}
}

var ahoi_interval_week_val = false;
var ahoi_interval_month_val = false;

// Visit the site in the background every 3.5 minutes - ensures that backups can progress if you've got the UD settings page open
if ('undefined' !== typeof ahoi_siteurl) {
	setInterval(function() {
jQuery.get(ahoi_siteurl+'/wp-cron.php');}, 210000);
}
	
function ahoi_activejobs_delete(jobid) {
	ahoi_aborted_jobs[jobid] = 1;
	jQuery('#ahoi-jobid-'+jobid).closest('.ahoi_row').addClass('deleting');
	ahoi_send_command('activejobs_delete', jobid, function(resp) {
		var job_row = jQuery('#ahoi-jobid-'+jobid).closest('.ahoi_row');
		job_row.addClass('deleting');

		if (resp.ok == 'Y') {
			jQuery('#ahoi-jobid-'+jobid).html(resp.m);
			job_row.remove();

			ahoi_show_notice(ahoilion.backup_aborted, 'warning');
		} else if ('N' == resp.ok) {
			job_row.removeClass('deleting');
			alert(resp.m);
		} else {
			job_row.removeClass('deleting');
			alert(ahoilion.unexpectedresponse);
			console.log(resp);
		}
	});
}

function ahoibackups_diskspace_entity(key) {
	jQuery('#ahoi_diskspaceused_'+key).html('<em>'+ahoilion.calculating+'</em>');
	ahoi_send_command('get_fragment', { fragment: 'disk_usage', data: key }, function(response) {
		jQuery('#ahoi_diskspaceused_'+key).html(response.output);
	}, { type: 'GET' });
}

/**
 * Open a modal with content fetched from an iframe
 *
 * @param {String} getwhat - the subaction parameter to pass to UD's AJAX handler
 * @param {String} title   - the title for the modal
 */
function ahoi_iframe_modal(getwhat, title) {
	var width = 780;
	var height = 500;
	jQuery('#ahoi-iframe-modal-innards').html('<iframe width="100%" height="430px" src="'+ajaxurl+'?action=ahoi_ajax&subaction='+getwhat+'&nonce='+ahoi_credentialtest_nonce+'"></iframe>');
	jQuery('#ahoi-iframe-modal').dialog({
		title: title, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			jQuery(this).dialog('option', 'width', width),
			jQuery(this).dialog('option', 'minHeight', 260);
			if (jQuery(window).height() > height) {
				jQuery(this).dialog('option', 'height', height);
			} else {
				jQuery(this).dialog('option', 'height', jQuery(window).height()-30);
			}
		}
	}).dialog('open');
}

function ahoi_html_modal(showwhat, title, width, height) {
	jQuery('#ahoi-iframe-modal-innards').html(showwhat);
	var ahoi_html_modal_buttons = {};
	if (width < 450) {
		ahoi_html_modal_buttons[ahoilion.close] = function() {
 jQuery(this).dialog("close"); };
	}
	jQuery('#ahoi-iframe-modal').dialog({
		title: title, buttons: ahoi_html_modal_buttons, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			jQuery(this).dialog('option', 'width', width),
			jQuery(this).dialog('option', 'minHeight', 260);
			if (jQuery(window).height() > height) {
				jQuery(this).dialog('option', 'height', height);
			} else {
				jQuery(this).dialog('option', 'height', jQuery(window).height()-30);
			}
		}
	}).dialog('open');
}

function ahoibackups_diskspace() {
	jQuery('#ahoi-navtab-backups-content .ahoi_diskspaceused').html('<em>'+ahoilion.calculating+'</em>');
	ahoi_send_command('get_fragment', { fragment: 'disk_usage', data: 'ahoi' }, function(response) {
		jQuery('#ahoi-navtab-backups-content .ahoi_diskspaceused').html(response.output);
	}, { type: 'GET' });
}
var lastlog_lastmessage = "";
function ahoibackups_deletefromserver(timestamp, type, findex) {
	if (!findex) findex=0;
	var pdata = {
		stage: 'delete',
		timestamp: timestamp,
		type: type,
		findex: findex
	};
	ahoi_send_command('ahoi_download_backup', pdata, null, { action: 'ahoi_download_backup', nonce: ahoi_download_nonce, nonce_key: '_wpnonce' });
}

function ahoibackups_downloadstage2(timestamp, type, findex) {
	location.href =ajaxurl+'?_wpnonce='+ahoi_download_nonce+'&timestamp='+timestamp+'&type='+type+'&stage=2&findex='+findex+'&action=ahoi_download_backup';
}

function ahoibackups_show_contents(timestamp, type, findex) {
	var modal_content = '<div id="ahoi_zip_files_container"><div id="ahoi_zip_info_container" class="ahoi_jstree_info_container"><p><span id="ahoi_zip_path_text">' + ahoilion.zip_file_contents_info + '</span> - <span id="ahoi_zip_size_text"></span></p></div><div id="ahoi_zip_files_jstree_container"><input type="search" id="zip_files_jstree_search" name="zip_files_jstree_search" placeholder="' + ahoilion.search + '"><div id="ahoi_zip_files_jstree" class="ahoi_jstree"></div></div></div>';

	ahoi_html_modal(modal_content, ahoilion.zip_file_contents, 780, 500);

	zip_files_jstree('zipbrowser', timestamp, type, findex);
}

/**
 * Creates the jstree and makes a call to the backend to dynamically get the tree nodes
 *
 * @param {string} entity     Entity for the jstree
 * @param {integer} timestamp Timestamp of the jstree
 * @param {string} type       Type of file to display in the JS tree
 * @param {array} findex      Index of Zip
 */
function zip_files_jstree(entity, timestamp, type, findex) {

	jQuery('#ahoi_zip_files_jstree').jstree({
		"core": {
			"multiple": false,
			"data": function (nodeid, callback) {
				ahoi_send_command('get_jstree_directory_nodes', {entity:entity, node:nodeid, timestamp:timestamp, type:type, findex:findex}, function(response) {
					if (response.hasOwnProperty('error')) {
						alert(response.error);
					} else {
						callback.call(this, response.nodes);
					}
				}, { error_callback: function(response, status, error_code, resp) {
						if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
						console.error(resp.fatal_error_message);
						jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+resp.fatal_error_message+'</p>');
						alert(resp.fatal_error_message);
						} else {
						var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
						jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+error_message+'</p>');
						console.log(error_message);
						alert(error_message);
						console.log(response);
						}
					}
				});
			},
			"error": function(error) {
				alert(error);
				console.log(error);
			},
		},
		"search": {
			"show_only_matches": true
		},
		"plugins": ["search", "sort"],
	});

	// Update modal title once tree loads
	jQuery('#ahoi_zip_files_jstree').on('ready.jstree', function(e, data) {
		jQuery('#ahoi-iframe-modal').dialog('option', 'title', ahoilion.zip_file_contents + ': ' + data.instance.get_node('#').children[0])
	});

	// Search function for jstree, this will hide nodes that don't match the search
	var timeout = false;
	jQuery('#zip_files_jstree_search').on('keyup', function () {
		if (timeout) { clearTimeout(timeout); }
		timeout = setTimeout(function () {
			var value = jQuery('#zip_files_jstree_search').val();
			jQuery('#ahoi_zip_files_jstree').jstree(true).search(value);
		}, 250);
	});

	// Detect change on the tree and update the input that has been marked as editing
	jQuery('#ahoi_zip_files_jstree').on("changed.jstree", function (e, data) {
		jQuery('#ahoi_zip_path_text').text(data.node.li_attr.path);
		
		if (data.node.li_attr.size) {
			jQuery('#ahoi_zip_size_text').text(data.node.li_attr.size);
		} else {
			jQuery('#ahoi_zip_size_text').text('');
		}
	});

}

/**
 * This function will clean up the ahoi downloader UI
 *
 * @param {object} item - the object pressed in the UI
 * @param {string} what - the file entity
 */
function remove_ahoi_downloader(item, what) {
	jQuery(item).closest('.ahoibackups_downloader').fadeOut().remove();
	if (0 == jQuery('.ahoibackups_downloader_container_'+what+' .ahoibackups_downloader').length) jQuery('.ahoibackups_downloader_container_'+what).remove();
}

/**
 * This function will prepare the downloader UI and kick of the request to download the file entities.
 *
 * @param {string}  base             - the base string for the id
 * @param {integer} backup_timestamp - the backup timestamp
 * @param {string}  what             - the file entity
 * @param {string}  whicharea        - the area we want to append the downloader
 * @param {string}  set_contents     - the contents we want to download
 * @param {string}  prettydate       - the pretty backup date
 * @param {boolean} async            - boolean to indicate if this is a async request or not
 */
function ahoi_downloader(base, backup_timestamp, what, whicharea, set_contents, prettydate, async) {
	
	if (typeof set_contents !== "string") set_contents = set_contents.toString();

	jQuery('.ahoi_downloadstatus').show();

	var set_contents = set_contents.split(',');
	var prdate = (prettydate) ? prettydate : backup_timestamp;

	// Old-style, from when it was a form
	// var data = jQuery('#ahoi-navtab-backups-content .uddownloadform_'+what+'_'+backup_timestamp+'_'+set_contents[i]).serialize();
	var nonce = jQuery('#ahoi-navtab-backups-content .uddownloadform_'+what+'_'+backup_timestamp+'_'+set_contents[0]).data('wp_nonce').toString();
	
	if (!jQuery('.ahoibackups_downloader_container_'+what).length) {
		jQuery(whicharea).append('<div class="ahoibackups_downloader_container_' + what + ' ahoi-downloader-box"></div>');
		jQuery('.ahoibackups_downloader_container_' + what).append('<strong>' + ahoilion.download + ' ' + what + ' (' + prdate + '):</strong>');
	}

	for (var i = 0; i < set_contents.length; i++) {
		// Create somewhere for the status to be found
		var stid = base+backup_timestamp+'_'+what+'_'+set_contents[i];
		var stid_selector = '.'+stid;
		var show_index = parseInt(set_contents[i]); show_index++;
		var itext = (0 == set_contents[i]) ? '' : ' ('+show_index+')';
		if (!jQuery(stid_selector).length) {
			jQuery('.ahoibackups_downloader_container_'+what).append('<div class="'+stid+' ahoibackups_downloader"><button onclick="remove_ahoi_downloader(this, \''+what+'\');" type="button" class="button-link ahoi_downloadstatus__close" aria-label="Close"><span class="dashicons dashicons-no-alt"></span></button><strong>'+what+itext+'</strong>:<div class="raw">'+ahoilion.begunlooking+'</div><div class="file '+stid+'_st"><div class="dlfileprogress" style="width: 0;"></div></div></div>');
			jQuery(stid_selector).data('downloaderfor', { base: base, nonce: backup_timestamp, what: what, index: set_contents[i] });
			setTimeout(function() {
					ahoi_activejobs_update(true);
				},
			1500);
		}
		jQuery(stid_selector).data('lasttimebegan', (new Date).getTime());
	}

	// Now send the actual request to kick it all off
	async = async ? true : false;

	var data = {
		type: what,
		timestamp: backup_timestamp,
		findex: set_contents
	};

	var options = {
		action: 'ahoi_download_backup',
		nonce_key: '_wpnonce',
		nonce: nonce,
		timeout: 10000,
		async: async
	}

	ahoi_send_command('ahoi_download_backup', data, null, options);

	// We don't want the form to submit as that replaces the document
	return false;
}

/**
 * Parse JSON string, including automatically detecting unwanted extra input and skipping it
 *
 * @param {string}  json_mix_str - JSON string which need to parse and convert to object
 * @param {boolean} analyse		 - if true, then the return format will contain information on the parsing, and parsing will skip attempting to JSON.parse() the entire string (will begin with trying to locate the actual JSON)
 *
 * @throws SyntaxError|String (including passing on what JSON.parse may throw) if a parsing error occurs.
 *
 * @returns Mixed parsed JSON object. Will only return if parsing is successful (otherwise, will throw). If analyse is true, then will rather return an object with properties (mixed)parsed, (integer)json_start_pos and (integer)json_end_pos
 */
function ahoi_parse_json(json_mix_str, analyse) {

	analyse = ('undefined' === typeof analyse) ? false : true;
	
	// Just try it - i.e. the 'default' case where things work (which can include extra whitespace/line-feeds, and simple strings, etc.).
	if (!analyse) {
		try {
			var result = JSON.parse(json_mix_str);
			return result;
		} catch (e) {
			console.log('Ahoi Backups: Exception when trying to parse JSON (1) - will attempt to fix/re-parse based upon first/last curly brackets');
			console.log(json_mix_str);
		}
	}

	var json_start_pos = json_mix_str.indexOf('{');
	var json_last_pos = json_mix_str.lastIndexOf('}');
	
	// Case where some php notice may be added after or before json string
	if (json_start_pos > -1 && json_last_pos > -1) {
		var json_str = json_mix_str.slice(json_start_pos, json_last_pos + 1);
		try {
			var parsed = JSON.parse(json_str);
			if (!analyse) { console.log('Ahoi Backups: JSON re-parse successful'); }
			return analyse ? { parsed: parsed, json_start_pos: json_start_pos, json_last_pos: json_last_pos + 1 } : parsed;
		} catch (e) {
			console.log('Ahoi Backups: Exception when trying to parse JSON (2) - will attempt to fix/re-parse based upon bracket counting');
			 
			var cursor = json_start_pos;
			var open_count = 0;
			var last_character = '';
			var inside_string = false;
			
			// Don't mistake this for a real JSON parser. Its aim is to improve the odds in real-world cases seen, not to arrive at universal perfection.
			while ((open_count > 0 || cursor == json_start_pos) && cursor <= json_last_pos) {
				
				var current_character = json_mix_str.charAt(cursor);
				
				if (!inside_string && '{' == current_character) {
					open_count++;
				} else if (!inside_string && '}' == current_character) {
					open_count--;
				} else if ('"' == current_character && '\\' != last_character) {
					inside_string = inside_string ? false : true;
				}
					
				last_character = current_character;
				cursor++;
			}
			console.log("Started at cursor="+json_start_pos+", ended at cursor="+cursor+" with result following:");
			console.log(json_mix_str.substring(json_start_pos, cursor));
			
			try {
				var parsed = JSON.parse(json_mix_str.substring(json_start_pos, cursor));
				console.log('Ahoi Backups: JSON re-parse successful');
				return analyse ? { parsed: parsed, json_start_pos: json_start_pos, json_last_pos: cursor } : parsed;
			} catch (e) {
				// Throw it again, so that our function works just like JSON.parse() in its behaviour.
				throw e;
			}
		}
	}

	throw "Ahoi Backups: could not parse the JSON";
	
}

// Catch HTTP errors if the download status check returns them
jQuery(document).ajaxError(function(event, jqxhr, settings, exception) {
	if (exception == null || exception == '') return;
	if (jqxhr.responseText == null || jqxhr.responseText == '') return;
	console.log("Error caught by Ahoi Backups ajaxError handler (follows) for "+settings.url);
	console.log(exception);
	if (settings.url.search(ajaxurl) == 0) {
		if (settings.url.search('subaction=downloadstatus') >= 0) {
			var timestamp = settings.url.match(/timestamp=\d+/);
			var type = settings.url.match(/type=[a-z]+/);
			var findex = settings.url.match(/findex=\d+/);
			var base = settings.url.match(/base=[a-z_]+/);
			findex = (findex instanceof Array) ? parseInt(findex[0].substr(7)) : 0;
			type = (type instanceof Array) ? type[0].substr(5) : '';
			base = (base instanceof Array) ? base[0].substr(5) : '';
			timestamp = (timestamp instanceof Array) ? parseInt(timestamp[0].substr(10)) : 0;
			if ('' != base && '' != type && timestamp >0) {
				var stid = base+timestamp+'_'+type+'_'+findex;
				jQuery('.'+stid+' .raw').html('<strong>'+ahoilion.error+'</strong> '+ahoilion.servererrorcode);
			}
		} else if (settings.url.search('subaction=restore_alldownloaded') >= 0) {
			// var timestamp = settings.url.match(/timestamp=\d+/);
			jQuery('#ahoi-restore-modal-stage2a').append('<br><strong>'+ahoilion.error+'</strong> '+ahoilion.servererrorcode+': '+exception);
		}
	}
});

function ahoi_restorer_checkstage2(doalert) {
	// How many left?
	var stilldownloading = jQuery('#ahoi_downloadstatus2 .file').length;
	if (stilldownloading > 0) {
		if (doalert) { alert(ahoilion.stilldownloading); }
		return;
	}
	// Allow pressing 'Restore' to proceed
	jQuery('.ahoi-restore--next-step').prop('disabled', true);
	jQuery('#ahoi-restore-modal-stage2a').html('<span class="dashicons dashicons-update rotate"></span> '+ahoilion.preparing_backup_files);
	ahoi_send_command('restore_alldownloaded', {
		timestamp: jQuery('#ahoi_restore_timestamp').val(),
		restoreopts: jQuery('#ahoi_restore_form').serialize()
	}, function(resp, status, data) {
		var info = null;
		jQuery('#ahoi_restorer_restore_options').val('');
		jQuery('.ahoi-restore--next-step').prop('disabled', false);
		try {
			// var resp = ahoi_parse_json(data);
			if (null == resp) {
				jQuery('#ahoi-restore-modal-stage2a').html(ahoilion.emptyresponse);
				return;
			}
			var report = resp.m;
			if (resp.w != '') {
				report = report + '<div class="notice inline notice-warning"><p><span class="dashicons dashicons-warning"></span> <strong>' + ahoilion.warnings +'</strong></p>' + resp.w + '</div>';
			}
			if (resp.e != '') {
				report = report + '<div class="notice inline notice-error"><p><span class="dashicons dashicons-dismiss"></span> <strong>' + ahoilion.errors+'</strong></p>' + resp.e + '</div>';
			} else {
				ahoi_restore_stage = 3;
			}
			if (resp.hasOwnProperty('i')) {
				// Store the information passed back from the backup scan
				try {
					info = ahoi_parse_json(resp.i);
// if (info.hasOwnProperty('multisite') && info.multisite && info.hasOwnProperty('same_url') && info.same_url) {
					if (info.hasOwnProperty('addui')) {
						console.log("Further UI options are being displayed");
						var addui = info.addui;
						report += '<div id="ahoi_restoreoptions_ui">'+addui+'</div>';
						if (typeof JSON == 'object' && typeof JSON.stringify == 'function') {
							// If possible, remove from the stored info, to prevent passing back potentially large amounts of unwanted data
							delete info.addui;
							resp.i = JSON.stringify(info);
						}
					}
					if (info.hasOwnProperty('php_max_input_vars')) {
						php_max_input_vars = parseInt(info.php_max_input_vars);
					}
					if (info.hasOwnProperty('skipped_db_scan')) {
						skipped_db_scan = parseInt(info.skipped_db_scan);
					}
				} catch (err) {
					console.log(err);
					console.log(resp);
				}
				jQuery('#ahoi_restorer_backup_info').val(resp.i);
			} else {
				jQuery('#ahoi_restorer_backup_info').val();
			}
			jQuery('#ahoi-restore-modal-stage2a').html(report);
			jQuery('.ahoi-restore--next-step').text(ahoilion.restore);
			if (jQuery('#ahoi-restore-modal-stage2a .ahoi_select2').length > 0) {
				jQuery('#ahoi-restore-modal-stage2a .ahoi_select2').select2();
			}
		} catch (err) {
			console.log(data);
			console.log(err);
			jQuery('#ahoi-restore-modal-stage2a').text(ahoilion.jsonnotunderstood+' '+ahoilion.errordata+": "+data).html();
		}
	}, { error_callback: function(response, status, error_code, resp) {
			if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
				console.error(resp.fatal_error_message);
				jQuery('#ahoi-restore-modal-stage2a').html('<p class="ahoi-failure">'+resp.fatal_error_message+'</p>');
				alert(resp.fatal_error_message);
			} else {
				var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
				jQuery('#ahoi-restore-modal-stage2a').html('<p class="ahoi-failure">'+error_message+'</p>');
				console.log(error_message);
				alert(error_message);
				console.log(response);
			}
		}
	});
}

function ahoi_downloader_status_update(download_status, response_raw) {
	
	var cancel_repeat = 0;

	jQuery(download_status).each(function (x, dstatus) {
		if (dstatus.base == '') return;
		
		var stid = dstatus.base + dstatus.timestamp + '_' + dstatus.what + '_' + dstatus.findex;
		var stid_selector = '.' + stid;
		
		if (dstatus.e != null) {
			jQuery(stid_selector + ' .raw').html('<strong>' + ahoilion.error + '</strong> ' + dstatus.e);
			console.log(dstatus);
		} else if (dstatus.p != null) {
			jQuery(stid_selector + '_st .dlfileprogress').width(dstatus.p + '%');
			// jQuery(stid_selector+'_st .dlsofar').html(Math.round(dstatus.s/1024));
			// jQuery(stid_selector+'_st .dlsize').html(Math.round(dstatus.t/1024));

			// Is a restart appropriate?
			// dstatus.a, if set, indicates that a) the download is incomplete and b) the value is the number of seconds since the file was last modified...
			if (dstatus.a != null && dstatus.a > 0) {
				var timenow = (new Date).getTime();
				var lasttimebegan = jQuery(stid_selector).data('lasttimebegan');
				// Remember that this is in milliseconds
				var sincelastrestart = timenow - lasttimebegan;
				if (dstatus.a > 90 && sincelastrestart > 60000) {
					console.log(dstatus.timestamp + " " + dstatus.what + " " + dstatus.findex + ": restarting download: file_age=" + dstatus.a + ", sincelastrestart_ms=" + sincelastrestart);
					jQuery(stid_selector).data('lasttimebegan', (new Date).getTime());

					var $original_button = jQuery('#ahoi-navtab-backups-content .uddownloadform_' + dstatus.what + '_' + dstatus.timestamp + '_' + dstatus.findex);

					var data = {
						type: dstatus.what,
						timestamp: dstatus.timestamp,
						findex: dstatus.findex
					};

					var options = {
						action: 'ahoi_download_backup',
						nonce_key: '_wpnonce',
						nonce: $original_button.data('wp_nonce').toString(),
						timeout: 10000
					};

					ahoi_send_command('ahoi_download_backup', data, null, options);

					jQuery(stid_selector).data('lasttimebegan', (new Date).getTime());
				}
			}

			if (dstatus.m != null) {
				if (dstatus.p >= 100 && 'udrestoredlstatus_' == dstatus.base) {
					jQuery(stid_selector + ' .raw').html(dstatus.m);
					jQuery(stid_selector).fadeOut('slow', function () {
						remove_ahoi_downloader(this, dstatus.what);
						ahoi_restorer_checkstage2(0);
					});
				} else if (dstatus.p < 100 || dstatus.base != 'uddlstatus_') {
					jQuery(stid_selector + ' .raw').html(dstatus.m);
				} else {
					var file_ready_actions = ahoilion.fileready + ' ' + '(size: ' + convert_numeric_size_to_text(dstatus.s) + '). ' + ahoilion.actions + ':\
				<button class="button" type="button" onclick="ahoibackups_downloadstage2(\''+ dstatus.timestamp + '\', \'' + dstatus.what + '\', \'' + dstatus.findex + '\')\">' + ahoilion.downloadtocomputer + '</button> \
				<button class="button" id="uddownloaddelete_'+ dstatus.timestamp + '_' + dstatus.what + '" type="button" onclick="ahoibackups_deletefromserver(\'' + dstatus.timestamp + '\', \'' + dstatus.what + '\', \'' + dstatus.findex + '\')\">' + ahoilion.deletefromserver + '</button>';

					if (dstatus.hasOwnProperty('can_show_contents') && dstatus.can_show_contents) {
						file_ready_actions += ' <button class="button" type="button" onclick="ahoibackups_show_contents(\'' + dstatus.timestamp + '\', \'' + dstatus.what + '\', \'' + dstatus.findex + '\')\">' + ahoilion.browse_contents + '</button>';
					}
					jQuery(stid_selector + ' .raw').html(file_ready_actions);
					jQuery(stid_selector + '_st').remove();
				}
			}
			// dlstatus_lastlog = response_raw;
		} else if (dstatus.m != null) {
			jQuery(stid_selector + ' .raw').html(dstatus.m);
		} else {
			jQuery(stid_selector + ' .raw').html(ahoilion.jsonnotunderstood + ' (' + response_raw + ')');
			cancel_repeat = 1;
		}
	});

	return cancel_repeat;
}

/**
 * Converts a number of bytes into a suitable textual unit value
 *
 * @param {long} bytes
 * @returns string
 */
function convert_numeric_size_to_text(bytes) {
	if (1024 > bytes) {
		return bytes + " b";
	} else if (1024 * 1024 >bytes) {
		return (bytes / 1024).toFixed(2) + " KB";
	} else if (1024 * 1024 * 1024 > bytes ) {
		return (bytes / (1024 * 1024)).toFixed(2) + " MB";
	} else {
		return (bytes / (1024 * 1024 * 1024)).toFixed(2) + " GB";
	}
}

/**
 * Function that sets up a ajax call to start a backup
 *
 * @param {Integer} backupnow_nodb            Indicate whether the database should be backed up: valid values are 0, 1
 * @param {Integer} backupnow_nofiles         Indicate whether any files should be backed up: valid values are 0, 1
 * @param {Integer} backupnow_nocloud         Indicate whether the backup should be uploaded to cloud storage: valid values are 0, 1
 * @param {String}  onlythesefileentities     A csv list of file entities to be backed up
 * @param {Array}   extradata                 any extra data to be added
 * @param {String}  label                     A optional label to be added to a backup
 * @param {String}  onlythesetableentities    A csv list of table entities to be backed up
 * @param {String}  only_these_cloud_services An array of remote sorage locations to be backed up to
 */
function ahoi_backupnow_go(backupnow_nodb, backupnow_nofiles, backupnow_nocloud, onlythesefileentities, extradata, label, onlythesetableentities, only_these_cloud_services) {

	var params = {
		backupnow_nodb: backupnow_nodb,
		backupnow_nofiles: backupnow_nofiles,
		backupnow_nocloud: backupnow_nocloud,
		backupnow_label: label,
		extradata: extradata
	};
	
	if ('' != onlythesefileentities) {
		params.onlythisfileentity = onlythesefileentities;
	}

	if ('' != only_these_cloud_services) {
		params.only_these_cloud_services = only_these_cloud_services;
	}
	
	params.always_keep = (typeof extradata.always_keep !== 'undefined') ? extradata.always_keep : 0;
	delete extradata.always_keep;

// Display Request start message
	if (!jQuery('.ahoi_requeststart').length) {
		var requeststart_el = jQuery('<div class="ahoi_requeststart" />').html('<span class="spinner is-active ahoi-spinner"></span> '+ahoilion.requeststart);
		requeststart_el.data('remove', false);
		setTimeout(
			function() {
				requeststart_el.data('remove', true);
			},
			3000
		);
		setTimeout(
			function() {
				requeststart_el.remove();
			},
			75000
		);
		jQuery('#ahoi_activejobsrow').before(requeststart_el);
	}
	
	ahoi_activejobslist_backupnownonce_only = 1;
	ahoi_send_command('backupnow', params, function(resp) {
		if (resp.hasOwnProperty('error')) {
			jQuery('.ahoi_requeststart').remove();
			alert(resp.error);
			return;
		}
		jQuery('#ahoi_backup_started').html(resp.m);
		if (resp.hasOwnProperty('nonce')) {
			// Can't return it from this context
			ahoi_backupnow_nonce = resp.nonce;
			console.log("Ahoi Backups: ID of started job: "+ahoi_backupnow_nonce);
		}
		setTimeout(function() {
			ahoi_activejobs_update(true);}, 500);
	});
}

jQuery(function($) {

// Delete button
	$('#ahoi-navtab-backups-content').on('click', '.js--delete-selected-backups', function(e) {
		e.preventDefault();
		ahoi_deleteallselected();
	});

	$('#ahoi-navtab-backups-content').on('click', '.ahoi_existing_backups .backup-select input', function(e) {
		// e.preventDefault();
		ahoi_backups_selection.toggle($(this).closest('.ahoi_existing_backups_row'));
	});

	$('#ahoi-navtab-backups-content').on('click', '#cb-select-all', function(e) {
		if ($(this).is(':checked')) {
			ahoi_backups_selection.selectAll();
		} else {
			ahoi_backups_selection.deselectAll();
		}
	});

$('#ahoi-navtab-backups-content').on('click', '.js--select-all-backups', function(e) {
		ahoi_backups_selection.selectAll();
	});
	
	$('#ahoi-navtab-backups-content').on('click', '.js--deselect-all-backups', function(e) {
		ahoi_backups_selection.deselectAll();
	});
	
	$('#ahoi-navtab-backups-content').on('click', '.ahoi_existing_backups .ahoi_existing_backups_row', function(e) {
		if (!e.ctrlKey && !e.metaKey) return;
		if (e.shiftKey) {
			// it's multiple range selection, it requires the user to hold shift+ctrl buttons during the range selection, the initial and the new starting index is saved in firstMultipleSelectionIndex variable
			if ("undefined" == typeof ahoi_backups_selection.firstMultipleSelectionIndex) {
				// if all the above conditions are fulfilled then we need to set up the keyup event handler only for range selection operation. By doing it, we also ignore the Apple Command (metaKey) keycode checking which varies among the browser https://unixpapa.com/js/key.html
				$(document).on('keyup.MultipleSelection', function(e) {
					// multiple range selection operation requires the user to hold ctrl/cmd + shift buttons all the time during the selections, the range selection operation will be canceled if the user releases one of the held buttons (shitf or ctrl/cmd) and if that happens the highlight mode will stop working
					ahoi_backups_selection.unregister_highlight_mode();
					// once this event handler has been triggered and the highlight mode has been turned off, this event handler needs to be removed by using its namespace .MultipleSelection
					$(document).off('.MultipleSelection');
				});
				ahoi_backups_selection.select(this);
				$(this).addClass('range-selection-start');
				ahoi_backups_selection.register_highlight_mode();
			} else {
				ahoi_backups_selection.selectAllInBetween(this);
				jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').removeClass('range-selection');
			}
			// set the new starting index to the ending range index
			ahoi_backups_selection.firstMultipleSelectionIndex = this.rowIndex - 1;
		} else {
			ahoi_backups_selection.toggle(this);
		}
	});

	ahoi_backups_selection.checkSelectionStatus();

$('#backupnow_includefiles_showmoreoptions').on('click', function(e) {
		e.preventDefault();
		$('#backupnow_includefiles_moreoptions').toggle();
	});

$('#ahoi-navtab-backups-content').on('click', 'a.ahoi_diskspaceused_update',function(e) {
		e.preventDefault();
		ahoibackups_diskspace();
	});

$('#ahoi-navtab-backups-content a.ahoi_uploader_toggle').on('click', function(e) {
		e.preventDefault();
		$('#ahoi-plupload-modal').slideToggle();
	});
	
	$('#ahoi-navtab-backups-content a.ahoi_rescan_local').on('click', function(e) {
		e.preventDefault();
		ahoi_updatehistory(1, 0);
	});
	
	$('#ahoi-navtab-backups-content a.ahoi_rescan_remote').on('click', function(e) {
		e.preventDefault();
		if (!confirm(ahoilion.remote_scan_warning)) return;
		ahoi_updatehistory(1, 1);
	});
	
	jQuery("#ahoi-navtab-settings-content").on('input', "form input:not('.udignorechange'), form textarea:not('.udignorechange')", function(e) {
		ahoi_settings_form_changed = true;
	});

	jQuery("#ahoi-navtab-settings-content").on('change', "form select", function(e) {
		ahoi_settings_form_changed = true;
	});

	jQuery("#ahoi-navtab-settings-content").on('click', "form input[type='submit']", function (e) {
		ahoi_settings_form_changed = false;
	});

if (jQuery('#ahoi-navtab-backups-content').length) {
		// setTimeout(function(){ahoi_showlastlog(true);}, 1200);
		setInterval(function() {
			ahoi_activejobs_update(false);}, 1250);
	}
	
	// Give the buttons of the dialogs the style of WordPress
	$(document).on('dialogopen dialogresize', function() {
		$('.ui-dialog-buttonset').each(function() {
			$(this).find('button').addClass('button').first().addClass('button-primary');
		});
	});

	var ahoi_message_modal_buttons = {};
	ahoi_message_modal_buttons[ahoilion.close] = function() {
		 jQuery(this).dialog("close");
	};
	jQuery("#ahoi-message-modal").dialog({
		autoOpen: false, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			$(this).dialog('option', 'width', 520);
			$(this).dialog('option', 'minHeight', 260);
			if ($(window).height() > 360 ) {
				$(this).dialog('option', 'height', 360);
			} else {
				$(this).dialog('option', 'height', $(window).height()-30);
			}
		},
		modal: true,
		buttons: ahoi_message_modal_buttons
	});
	
	var ahoi_delete_modal_buttons = {};
	ahoi_delete_modal_buttons[ahoilion.deletebutton] = function() {
		ahoi_remove_backup_sets(0, 0, 0, 0, [], false);
	};

/**
	 * Perform a manual backup sets deletion
	 *
	 * @param {integer} deleted_counter        - The total number of local and remote files that have successfully been removed already. This and the next three parameters are used recursively so that the final total can be displayed to the user in a display message.
	 * @param {integer} backup_local           - The total number of local files that have been removed
	 * @param {integer} backup_remote          - The total number of remote files that have successfully been removed
	 * @param {integer} backup_sets            - The total number of backup sets that have been deleted
	 * @param {array}   processed_instance_ids - An array that contains a group of storage instance IDs that have been processed
	 * @param {boolean} is_continuation        - Whether or not the backup sets deletion is a continuation of an ongoing deletion
	 */
	function ahoi_remove_backup_sets(deleted_counter, backup_local, backup_remote, backup_sets, processed_instance_ids, is_continuation) {
		jQuery("#ahoi-delete-modal").dialog('close');
		var deleted_files_counter = deleted_counter;
		var local_deleted = backup_local;
		var remote_deleted = backup_remote;
		var sets_deleted = backup_sets;
		var error_log_prompt = '';
		
		var form_data = jQuery('#ahoi_delete_form').serializeArray();
		var data = {};

		$.each(form_data, function() {
			if (undefined !== data[this.name]) {
				if (!data[this.name].push) {
					data[this.name] = [data[this.name]];
				}
				data[this.name].push(this.value || '');
			} else {
				data[this.name] = this.value || '';
			}
		});

		if (data.delete_remote) {
			jQuery('#ahoi-delete-waitwarning').find('.ahoi-deleting-remote').show();
		} else {
			jQuery('#ahoi-delete-waitwarning').find('.ahoi-deleting-remote').hide();
		}
		
		jQuery('#ahoi-delete-waitwarning').slideDown().addClass('active');

		data.remote_delete_limit = ahoilion.remote_delete_limit;
		data.processed_instance_ids = processed_instance_ids;
		data.is_continuation = is_continuation;
		
		delete data.action;
		delete data.subaction;
		delete data.nonce;
		
		ahoi_send_command('deleteset', data, function(resp) {
			if (!resp.hasOwnProperty('result') || resp.result == null) {
				jQuery('#ahoi-delete-waitwarning').slideUp();
				return;
			}
			if (resp.result == 'error') {
				jQuery('#ahoi-delete-waitwarning').slideUp();
				alert(ahoilion.error+' '+resp.message);
			} else if (resp.result == 'continue') {
				deleted_files_counter = deleted_files_counter + resp.backup_local + resp.backup_remote;
				local_deleted = local_deleted + resp.backup_local;
				remote_deleted = remote_deleted + resp.backup_remote;
				sets_deleted = sets_deleted + resp.backup_sets;
				var deleted_timestamps = resp.deleted_timestamps.split(',');
				for (var i = 0; i < deleted_timestamps.length; i++) {
					var timestamp = deleted_timestamps[i];
					jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups_row_' + timestamp).slideUp().remove();
				}
				jQuery('#ahoi_delete_timestamp').val(resp.timestamps);
				jQuery('#ahoi-deleted-files-total').text(deleted_files_counter + ' ' + ahoilion.remote_files_deleted);
				ahoi_remove_backup_sets(deleted_files_counter, local_deleted, remote_deleted, sets_deleted, resp.processed_instance_ids, true);
			} else if (resp.result == 'success') {

				setTimeout(function() {
					jQuery('#ahoi-deleted-files-total').text('');
					jQuery('#ahoi-delete-waitwarning').slideUp();
				}, 500);
				
				update_backupnow_modal(resp);

				if (resp.hasOwnProperty('backupnow_file_entities')) {
					impossible_increment_entities = resp.backupnow_file_entities;
				}

				if (resp.hasOwnProperty('count_backups')) {
					jQuery('#ahoi-existing-backups-heading').html(ahoilion.existing_backups+' <span class="ahoi_existing_backups_count">('+resp.count_backups+')</span>');
				}
				var deleted_timestamps = resp.deleted_timestamps.split(',');
				for (var i = 0; i < deleted_timestamps.length; i++) {
					var timestamp = deleted_timestamps[i];
					jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups_row_' + timestamp).slideUp().remove();
				}

				ahoi_backups_selection.checkSelectionStatus();

				if (resp.hasOwnProperty('count_backups') && 0 == resp.count_backups) {
					jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').empty().append(jQuery('<p class="ahoi-no-backups-msg"></p>').text(ahoilion.no_backups));
				}

				ahoi_history_lastchecksum = false;

				local_deleted = local_deleted + resp.backup_local;
				remote_deleted = remote_deleted + resp.backup_remote;
				sets_deleted = sets_deleted + resp.backup_sets;
				if ('' != resp.error_messages) {
					error_log_prompt = ahoilion.delete_error_log_prompt;
				}
					
				var result_message = [resp.set_message + " " + sets_deleted, resp.local_message + " " + local_deleted, resp.remote_message + " " + remote_deleted].join(', ') + '.';
				if ('' != resp.error_messages) result_message += ' ' + resp.error_messages + ' ' + error_log_prompt;
				ahoi_show_notice(result_message, '' == resp.error_messages ? 'success' : 'error');
			}
		});
	};

	ahoi_delete_modal_buttons[ahoilion.cancel] = function() {
 jQuery(this).dialog("close"); };
	jQuery("#ahoi-delete-modal").dialog({
		autoOpen: false, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			$(this).css('minHeight', 83);
		},
		modal: true,
		buttons: ahoi_delete_modal_buttons
	});

	var ahoi_restore_modal = {
		initialized: false,
		init: function() {
			if (this.initialized) return;
			
			this.initialized = true;

			// Setup cancel button events
			$('.ahoi-restore--cancel').on('click', function(e) {
				e.preventDefault();
				jQuery('#ahoi_downloadstatus2').html('');
				this.close();
			}.bind(this));

			this.default_next_text = $('.ahoi-restore--next-step').eq(0).text();

			// Setup next button event
			$('.ahoi-restore--next-step').on('click', function(e) {
				e.preventDefault();
				this.process_next_action();
			}.bind(this));
		},
		close: function() {
			$('.ahoi_restore_container').hide();
			$('.ahoi-backups-overview').show();
		},
		open: function() {
			this.init();
			// reset elements
			$('#ahoi-restore-modal-stage1').show();
			$('#ahoi-restore-modal-stage2').hide();
			$('#ahoi-restore-modal-stage2a').html('');
			$('.ahoi-restore--next-step').text(this.default_next_text);
			$('.ahoi-restore--stages li').removeClass('active').first().addClass('active');
			// Show restoration window
			$('.ahoi-backups-overview').hide();
			$('.ahoi_restore_container').show();
			window.scrollTo(0, 0);
		},
		process_next_action: function() {
			var anyselected = 0;
			var moreselected = 0;
			var dbselected = 0;
			var pluginselected = 0;
			var themeselected = 0;
			var whichselected = [];
			// Make a list of what files we want
			var already_added_wpcore = 0;
			var meta_foreign = $('#ahoi_restore_meta_foreign').val();
			$('input[name="ahoi_restore[]"]').each(function(x, y) {
				if ($(y).is(':checked') && !$(y).is(':disabled')) {
					anyselected = 1;
					var howmany = $(y).data('howmany');
					var type = $(y).val();
					if ('more' == type) moreselected = 1;
					if ('db' == type) dbselected = 1;
					if ('plugins' == type) pluginselected = 1;
					if ('themes' == type) themeselected = 1;
					if (1 == meta_foreign || (2 == meta_foreign && 'db' != type)) {
						if ('wpcore' != type) {
							howmany = $('#ahoi_restore_form #ahoi_restore_wpcore').data('howmany');
						}
						type = 'wpcore';
					}
					if ('wpcore' != type || already_added_wpcore == 0) {
						var restobj = [ type, howmany ];
						whichselected.push(restobj);
						// alert($(y).val());
						if ('wpcore' == type) { already_added_wpcore = 1; }
					}
				}
			});
			if (1 == anyselected) {
				// Work out what to download
				if (1 == ahoi_restore_stage) {
					// meta_foreign == 1 : All-in-one format: the only thing to download, always, is wpcore
					// if ('1' == meta_foreign) {
					// whichselected = [];
					// whichselected.push([ 'wpcore', 0 ]);
					// } else if ('2' == meta_foreign) {
					// $(whichselected).each(function(x,y) {
					// restobj = whichselected[x];
					// });
					// whichselected = [];
					// whichselected.push([ 'wpcore', 0 ]);
					// }
					$('.ahoi-restore--stages li').removeClass('active').eq(1).addClass('active');
					$('#ahoi-restore-modal-stage1').slideUp('slow', function() {
						$('#ahoi-restore-modal-stage2').show(100, function() {
							ahoi_restore_stage = 2;
							var pretty_date = $('.ahoi_restore_date').first().text();
							// Create the downloader active widgets
			
							// See if we some are already known to be downloaded - in which case, skip creating the download widget. (That saves on HTTP round-trips, as each widget creates a new POST request. Of course, this is at the expense of one extra one here).
							var which_to_download = whichselected;
							var backup_timestamp = $('#ahoi_restore_timestamp').val();
			
							try {
								$('.ahoi-restore--next-step').prop('disabled', true);
								$('#ahoi-restore-modal-stage2a').html('<span class="dashicons dashicons-update rotate"></span> '+ahoilion.maybe_downloading_entities);
								ahoi_send_command('whichdownloadsneeded', {
									downloads: whichselected,
									timestamp: backup_timestamp
								}, function(response) {
									$('.ahoi-restore--next-step').prop('disabled', false);
									if (response.hasOwnProperty('downloads')) {
										console.log('Ahoi Backups: items which still require downloading follow');
										which_to_download = response.downloads;
										console.log(which_to_download);
									}
			
									// Kick off any downloads, if needed
									if (0 == which_to_download.length) {
										ahoi_restorer_checkstage2(0);
									} else {
										for (var i=0; i<which_to_download.length; i++) {
											// ahoi_downloader(base, backup_timestamp, what, whicharea, set_contents, prettydate, async)
											ahoi_downloader('udrestoredlstatus_', backup_timestamp, which_to_download[i][0], '#ahoi_downloadstatus2', which_to_download[i][1], pretty_date, true);
										}
									}
		
								}, { alert_on_error: false, error_callback: function(response, status, error_code, resp) {
										if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
										console.error(resp.fatal_error_message);
										$('#ahoi-restore-modal-stage2a').html('<p class="ahoi-failure">'+resp.fatal_error_message+'</p>');
										} else {
										var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
										$('#ahoi-restore-modal-stage2a').html('<p class="ahoi-failure">'+error_message+'</p>');
										console.log(error_message);
										console.log(response);
										}
									}
								});
							} catch (err) {
								console.log("Ahoi Backups: error (follows) when looking for items needing downloading");
								console.log(err);
								alert(ahoilion.jsonnotunderstood);
							}
						});
					});
	
					// Make sure all are downloaded
				} else if (2 == ahoi_restore_stage) {
					ahoi_restorer_checkstage2(1);
				} else if (3 == ahoi_restore_stage) {
					var continue_restore = 1;
					jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', true);
					$('#ahoi_restoreoptions_ui input.required').each(function(index) {
						if (continue_restore == 0) return;
						var sitename = $(this).val();
						if (sitename == '') {
							alert(ahoilion.pleasefillinrequired);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							continue_restore = 0;
						} else if ($(this).attr('pattern') != '') {
							var pattern = $(this).attr('pattern');
							var re = new RegExp(pattern, "g");
							if (!re.test(sitename)) {
								alert($(this).data('invalidpattern'));
								jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
								continue_restore = 0;
							}
						}
					});

					if (1 == dbselected) {
						
						anyselected = 0;
					
						jQuery('input[name="ahoi_restore_tables_options[]"').each(function (x, y) {
							if (jQuery(y).is(':checked') && !jQuery(y).is(':disabled')) anyselected = 1;
						});
						
						if (0 == anyselected && !skipped_db_scan) {
							alert(ahoilion.youdidnotselectany);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							return;
						}
					}

					if (1 == pluginselected) {

						anyselected = 0;

						if (!jQuery(".ahoibackups_restore_plugins_options_container").length) anyselected = 1;

						jQuery('input[name="ahoi_restore_plugins_options[]"').each(function (x, y) {
							if (jQuery(y).is(':checked') && !jQuery(y).is(':disabled')) anyselected = 1;
						});
						
						if (0 == anyselected) {
							alert(ahoilion.youdidnotselectany);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							return;
						}
					}

					if (1 == themeselected) {

						anyselected = 0;

						if (!jQuery(".ahoibackups_restore_themes_options_container").length) anyselected = 1;

						jQuery('input[name="ahoi_restore_themes_options[]"').each(function (x, y) {
							if (jQuery(y).is(':checked') && !jQuery(y).is(':disabled')) anyselected = 1;
						});
						
						if (0 == anyselected) {
							alert(ahoilion.youdidnotselectany);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							return;
						}
					}

					if (1 == moreselected) {
					
						anyselected = 0;
					
						jQuery('input[name="ahoi_include_more_index[]"').each(function (x, y) {
							if (jQuery(y).is(':checked') && !jQuery(y).is(':disabled')) {
								anyselected = 1;
								if ('' == jQuery('#ahoi_include_more_path_restore' + x).val()) {
									alert(ahoilion.emptyrestorepath);
								}
							}
						});
						
						if (0 == anyselected) {
							alert(ahoilion.youdidnotselectany);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							return;
						}
					}

					if (!continue_restore) return;
					var restore_options = $('#ahoi_restoreoptions_ui select, #ahoi_restoreoptions_ui input').serialize();

					// jQuery serialize does not pick up unchecked checkboxes, but we want to include these so that we have a list of table/plugins/themes the user does not want to restore we prepend these with ahoi-skip-{entity}- and check this on the backend
					var entities = ['tables', 'plugins', 'themes'];

					jQuery.each(entities, function(i, entity) {
						jQuery.each(jQuery('input[name="ahoi_restore_' + entity + '_options[]').filter(function(idx) {
							return jQuery(this).prop('checked') === false
						}), function(idx, el) {
							restore_options += '&' + jQuery(el).attr('name') + '=' + 'ahoi-skip-' + entity + '-' + jQuery(el).val();
						});
					})

					console.log("Restore options: "+restore_options);

					if (typeof php_max_input_vars !== 'undefined') {
						var restore_options_length = restore_options.split("&").length;
						var warning_template_start = '<div class="notice inline notice-warning"><p><span class="dashicons dashicons-warning"></span> <strong>' + ahoilion.warnings +'</strong></p><ul id="ahoi_restore_warnings">';
						var warning_template_end = '</ul></div>';

						// If we can't detect the php_max_input_vars assume the PHP default of 1000
						if (!php_max_input_vars && 1000 <= restore_options_length) {
							console.log('Restore options: ' + restore_options_length + ' PHP max input vars not detected; using default: 1000');
						} else if (php_max_input_vars && restore_options_length >= php_max_input_vars) {
							var warning = '<li>' + ahoilion.php_max_input_vars_detected_warning + '</li>';
							if (1 != jQuery('#ahoi-restore-modal-stage2a .notice-warning').length) {
								var final_warning = warning_template_start + warning + warning_template_end;
								jQuery('#ahoi_restoreoptions_ui').prepend(final_warning);
							} else {
								jQuery('#ahoi-restore-modal-stage2a #ahoi_restore_warnings').append(warning);
							}
							console.log('Restore options: ' + restore_options_length + ' PHP max input vars: ' + php_max_input_vars);
							jQuery('.ahoi-restore--next-step, .ahoi-restore--cancel').prop('disabled', false);
							php_max_input_vars = undefined;
							return;
						}
					}

					$('#ahoi_restorer_restore_options').val(restore_options);
					// This must be done last, as it wipes out the section with #ahoi_restoreoptions_ui
					$('#ahoi-restore-modal-stage2a').html(ahoilion.restore_proceeding);
					$('#ahoi_restore_form').trigger('submit');
					// In progress; prevent the button being pressed again
					ahoi_restore_stage = 4;
				}
			} else {
				alert(ahoilion.youdidnotselectany);
			}
		}
	}
	
	jQuery("#ahoi-iframe-modal").dialog({
		autoOpen: false, height: 500, width: 780, modal: true
	});

var backupnow_modal_buttons = {};
	backupnow_modal_buttons[ahoilion.backupnow] = function() {

		var backupnow_nodb = jQuery('#backupnow_includedb').is(':checked') ? 0 : 1;
		var backupnow_nofiles = jQuery('#backupnow_includefiles').is(':checked') ? 0 : 1;
		var backupnow_nocloud = jQuery('#backupnow_includecloud').is(':checked') ? 0 : 1;
		var always_keep = jQuery('#always_keep').is(':checked') ? 1 : 0;
		var onlythesefileentities = backupnow_whichfiles_checked('');

		if ('' == onlythesefileentities && 0 == backupnow_nofiles) {
			alert(ahoilion.nofileschosen);
			jQuery('#backupnow_includefiles_moreoptions').show();
			return;
		}

		if (backupnow_nodb && backupnow_nofiles) {
			alert(ahoilion.excludedeverything);
			return;
		}
		
		jQuery(this).dialog("close");

		setTimeout(function() {
			jQuery('#ahoi_lastlogmessagerow').fadeOut('slow', function() {
				jQuery(this).fadeIn('slow');
			});
		}, 1700);
	
		ahoi_backupnow_go(backupnow_nodb, backupnow_nofiles, backupnow_nocloud, onlythesefileentities, {always_keep: always_keep}, jQuery('#backupnow_label').val());
	};
	backupnow_modal_buttons[ahoilion.cancel] = function() {
	jQuery(this).dialog("close"); };

	jQuery("#ahoi-backupnow-modal").dialog({
		autoOpen: false, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			$(this).dialog('option', 'width', 610);
			$(this).dialog('option', 'height', 'auto');
		},
		modal: true,
		buttons: backupnow_modal_buttons
	});

	jQuery("#ahoi-poplog").dialog({
		autoOpen: false, modal: true, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			$(this).dialog('option', 'width', 860);
			$(this).dialog('option', 'minHeight', 260);
			if ($(window).height() > 600) {
				$(this).dialog('option', 'height', 600);
			} else {
				$(this).dialog('option', 'height', $(window).height()-50);
			}
		},
	});
	
	jQuery('#ahoi-navtab-settings-content .enableexpertmode').on('click', function() {
		jQuery('#ahoi-navtab-settings-content .expertmode').fadeIn();
		jQuery(this).parent().hide();
		return false;
	});
	
	jQuery('#ahoi-navtab-settings-content .backupdirrow').on('click', 'a.ahoi_backup_dir_reset', function() {
		jQuery('#updraft_dir').val('ahoi-backups'); return false;
	});

	function setup_file_entity_exclude_field(field, instant) {
		if (jQuery('#ahoi-navtab-settings-content #updraft_include_'+field).is(':checked')) {
			if (instant) {
				jQuery('#ahoi-navtab-settings-content #updraft_include_'+field+'_exclude_container').show();
			} else {
				jQuery('#ahoi-navtab-settings-content #updraft_include_'+field+'_exclude_container').slideDown();
			}
		} else {
			if (instant) {
				jQuery('#ahoi-navtab-settings-content #updraft_include_'+field+'_exclude').hide();
			} else {
				jQuery('#ahoi-navtab-settings-content #updraft_include_'+field+'_exclude_container').slideUp();
			}
		}
	}
	
	jQuery('#ahoi-navtab-settings-content .ahoi_include_entity').on('click', function() {
		var has_exclude_field = jQuery(this).data('toggle_exclude_field');
		if (has_exclude_field) {
			setup_file_entity_exclude_field(has_exclude_field, false);
		}
	});
	
	jQuery('.ahoi_exclude_entity_container').on('click', '.ahoi_exclude_entity_delete', function(event) {
		event.preventDefault();
		if (!confirm(ahoilion.exclude_rule_remove_conformation_msg))  return;
		
		var include_entity_name = jQuery(this).data('include-backup-file');
		jQuery.when(
			jQuery(this).closest('.ahoi_exclude_entity_wrapper').remove()
		).then(
			ahoi_exclude_entity_update(include_entity_name)
		);
	});
	
	jQuery('.ahoi_exclude_entity_container').on('click', '.ahoi_exclude_entity_edit', function(event) {
		event.preventDefault();
		var wrapper = jQuery(this).hide().closest('.ahoi_exclude_entity_wrapper');
		var input = wrapper.find('input');
		input.prop('readonly', false).trigger('focus');

		// place caret at the end of the text
		var input_val = input.val();
		input.val('');
		input.val(input_val);

		wrapper.find('.ahoi_exclude_entity_update').addClass('is-active').show();
	});
	
	jQuery('.ahoi_exclude_entity_container').on('click', '.ahoi_exclude_entity_update', function(event) {
		event.preventDefault();
		var wrapper = jQuery(this).closest('.ahoi_exclude_entity_wrapper');
		var include_backup_file = jQuery(this).data('include-backup-file')
		var exclude_item_val = wrapper.find('input').val().trim();
		
		var should_be_updated = false;
		if (exclude_item_val == wrapper.find('input').data('val')) {
			should_be_updated = true;
		} else if (ahoi_is_unique_exclude_rule(exclude_item_val, include_backup_file)) {
			should_be_updated = true;
		}
		
		if (should_be_updated) {
			jQuery(this).hide().removeClass('is-active');
			jQuery.when(
				wrapper.find('input').prop('readonly', 'readonly').data('val', exclude_item_val)
			).then(function() {
				wrapper.find('.ahoi_exclude_entity_edit').show();
				ahoi_exclude_entity_update(include_backup_file);
			});
		}
	});
	
	jQuery('#ahoi_exclude_modal').dialog({
		autoOpen: false, modal: true, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event,ui) {
			$(this).parent().trigger('focus');
			$(this).dialog('option', 'width', 520);
			$(this).dialog('option', 'minHeight', 260);
			if ($(window).height() > 579) {
				$(this).css('height', 'auto');
			} else if ($(window).height() < 580 && $(window).height() > 410) {
				$(this).dialog('option', 'height', 410);
				$(this).css('height', 'auto');
			} else {
				$(this).dialog('option', 'height', $(window).height()-20);
			}
		}
	});
	
	jQuery('#ahoi_include_others_exclude_container, #ahoi_include_uploads_exclude_container, .ahoi_exclude_container').on('click', 'a.ahoi_add_exclude_item', function(event) {
		event.preventDefault();
		var backup_entity = jQuery(this).data('include-backup-file');
		jQuery('#ahoi_exclude_modal_for').val(backup_entity);
		jQuery('#ahoi_exclude_modal_path').val(jQuery(this).data('path'));
		if ('uploads' == backup_entity) {
			jQuery('#ahoi-exclude-file-dir-prefix').html(jQuery('#ahoi-exclude-upload-base-dir').val());
		}
		jQuery('.ahoi-exclude-modal-reset').trigger('click');
		jQuery('#ahoi_exclude_modal').dialog('open');
	});
	
	jQuery('.ahoi-exclude-link').on('click', function(event) {
		event.preventDefault();
		var panel = jQuery(this).data('panel');
		if ('file-dir' == panel) {
			jQuery('#ahoi_exclude_files_folders_jstree').jstree({
				"core": {
					"multiple": false,
					"data": function (nodeid, callback) {
						ahoi_send_command('get_jstree_directory_nodes', {entity: 'filebrowser', node:nodeid, path: jQuery('#ahoi_exclude_modal_path').val(), findex: 0, skip_root_node: true}, function(response) {
						if (response.hasOwnProperty('error')) {
									alert(response.error);
													   } else {
		 callback.call(this, response.nodes);
													   }
						}, { error_callback: function(response, status, error_code, resp) {
								if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
								console.error(resp.fatal_error_message);
								jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+resp.fatal_error_message+'</p>');
								alert(resp.fatal_error_message);
									} else {
								var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
								jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+error_message+'</p>');
								console.log(error_message);
								alert(error_message);
								console.log(response);
									}
								}
						});
					},
					"error": function(error) {
						alert(error);
						console.log(error);
					},
				},
				"search": {
					"show_only_matches": true
				},
				"plugins": ["sort"],
			});
		} else if ('contain-clause' == panel) {
			jQuery('#ahoi_exclude_files_folders_wildcards_jstree').jstree({
				"core": {
					"multiple": false,
					"data": function (nodeid, callback) {
						ahoi_send_command('get_jstree_directory_nodes', {entity: 'filebrowser', directories_only: 1, node:nodeid, path: jQuery('#ahoi_exclude_modal_path').val(), findex: 0, skip_root_node: 0}, function(response) {
						if (response.hasOwnProperty('error')) {
									alert(response.error);
													   } else {
		 callback.call(this, response.nodes);
													   }
						}, { error_callback: function(response, status, error_code, resp) {
								if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
								console.error(resp.fatal_error_message);
								jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+resp.fatal_error_message+'</p>');
								alert(resp.fatal_error_message);
									} else {
								var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
								jQuery('#ahoi_zip_files_jstree').html('<p class="ahoi-failure">'+error_message+'</p>');
								console.log(error_message);
								alert(error_message);
								console.log(response);
									}
								}
						});
					},
					"error": function(error) {
						alert(error);
						console.log(error);
					},
				},
				"search": {
					"show_only_matches": true
				},
				"plugins": ["sort"],
			});
		}
		jQuery('#ahoi_exclude_modal_main').slideUp();
		jQuery('.ahoi-exclude-panel').hide();
		jQuery('.ahoi-exclude-panel[data-panel='+panel+']').slideDown();
	});
	
	jQuery('.ahoi-exclude-modal-reset').on('click', function(event) {
		event.preventDefault();
		jQuery('#ahoi_exclude_files_folders_jstree').jstree("destroy");
		jQuery('#ahoi_exclude_files_folders_wildcards_jstree').jstree("destroy");
		jQuery('#ahoi_exclude_extension_field').val('');
		jQuery('#ahoi_exclude_prefix_field').val('');
		jQuery('.ahoi-exclude-panel').slideUp();
		jQuery('#ahoi_exclude_modal_main').slideDown();
	});
	
	jQuery('.ahoi-exclude-submit').on('click', function() {
		var panel = jQuery(this).data('panel');
		var exclude_item_val = '';
		switch (panel) {
			case 'file-dir':
			var exclude_jstree_selected = jQuery("#ahoi_exclude_files_folders_jstree").jstree("get_selected");
			if (0 == exclude_jstree_selected.length) {
					alert(ahoilion.exclude_select_file_or_folder_msg);
					return;
				}
			var selected_file_or_folder = exclude_jstree_selected[0];
			var prefix_path = jQuery('#ahoi_exclude_modal_path').val();
			if (selected_file_or_folder.substr(0, prefix_path.length) == prefix_path) {
					selected_file_or_folder = selected_file_or_folder.substr(prefix_path.length, selected_file_or_folder.length);
				}
			if ('/' == selected_file_or_folder.charAt(0))  selected_file_or_folder = selected_file_or_folder.substr(1);
			if ('/' == selected_file_or_folder.charAt(selected_file_or_folder.length - 1))  selected_file_or_folder = selected_file_or_folder.substr(0, selected_file_or_folder.length - 1);
			exclude_item_val = selected_file_or_folder;
				break;
				
			case 'extension':
			var exclude_extension = jQuery('#ahoi_exclude_extension_field').val();
			if ('' == exclude_extension) {
					alert(ahoilion.exclude_type_ext_msg);
					return;
				}
			if (!exclude_extension.match(/^[0-9a-zA-Z]+$/)) {
					alert(ahoilion.exclude_ext_error_msg);
					return;
				}
			exclude_item_val = 'ext:'+exclude_extension;
				break;
				
			case 'begin-with':
			var prefix = jQuery('#ahoi_exclude_prefix_field').val();
			if ('' == prefix) {
					alert(ahoilion.exclude_type_prefix_msg);
					return;
				}
			if (!prefix.match(/^\s*[a-z-_\d,\s]+\s*$/i)) {
					alert(ahoilion.exclude_prefix_error_msg);
					return;
				}
			exclude_item_val = 'prefix:'+prefix;
				break;
				
			case 'contain-clause':
				var exclude_jstree_selected = jQuery("#ahoi_exclude_files_folders_wildcards_jstree").jstree("get_selected");
				if (0 == exclude_jstree_selected.length) {
					alert(ahoilion.exclude_select_folder_wildcards_msg);
					return;
				}
				var clause_val = jQuery(this).parents('div.ahoi-exclude-panel').find('div.clause-input-container input').val();
				jQuery(this).parents('div.ahoi-exclude-panel').find('div.clause-input-container input').val('');
				var clause_type = jQuery(this).parents('div.ahoi-exclude-panel').find('div.clause-input-container select').val();
				if ('' == clause_val) {
					alert(ahoilion.exclude_contain_error_msg);
					return;
				}
				jQuery(this).parents('div.ahoi-exclude-panel').find('div.clause-input-container select option').eq(0).prop('selected', true);
				var selected_file_or_folder = exclude_jstree_selected[0];
				var prefix_path = jQuery('#ahoi_exclude_modal_path').val();
				if (selected_file_or_folder.substr(0, prefix_path.length) == prefix_path) {
						selected_file_or_folder = selected_file_or_folder.substr(prefix_path.length, selected_file_or_folder.length);
				}
				if ('/' == selected_file_or_folder.charAt(0))  selected_file_or_folder = selected_file_or_folder.substr(1);
				if ('/' == selected_file_or_folder.charAt(selected_file_or_folder.length - 1))  selected_file_or_folder = selected_file_or_folder.substr(0, selected_file_or_folder.length - 1);
				exclude_item_val = selected_file_or_folder;
				if ('' !== exclude_item_val) exclude_item_val += '/';
				clause_val = clause_val.replace(/\*/g, '\\*');
				if ('beginning' === clause_type) {
					exclude_item_val += clause_val + '*';
				} else if ('middle' === clause_type) {
					exclude_item_val += '*' + clause_val + '*';
				} else if ('end' === clause_type) {
					exclude_item_val += '*' + clause_val;
				}
				break;
		
			default:
				return;
		}
		
		var include_backup_file = jQuery('#ahoi_exclude_modal_for').val();
		if (!ahoi_is_unique_exclude_rule(exclude_item_val, include_backup_file))  return;
		
		var exclude_entity_html = '<div class="ahoi_exclude_entity_wrapper"><input type="text" class="ahoi_exclude_entity_field updraft_include_' + include_backup_file + '_exclude_entity" name="updraft_include_' + include_backup_file + '_exclude_entity[]" value="' + exclude_item_val + '" data-val="' + exclude_item_val + '" data-include-backup-file="' + include_backup_file + '" readonly="readonly"><a href="#" class="ahoi_exclude_entity_edit dashicons dashicons-edit" data-include-backup-file="' + include_backup_file + '"></a><a href="#" class="ahoi_exclude_entity_update dashicons dashicons-yes" data-include-backup-file="' + include_backup_file + '" style="display: none;"></a><a href="#" class="ahoi_exclude_entity_delete dashicons dashicons-no" data-include-backup-file="' + include_backup_file + '"></a></div>';
		jQuery('.ahoi_exclude_entity_container[data-include-backup-file="' + include_backup_file + '"]').append(exclude_entity_html);
		ahoi_exclude_entity_update(include_backup_file);
		jQuery('#ahoi_exclude_modal').dialog('close');
	});

jQuery('#ahoibackups-phpinfo').on('click', function(e) {
		e.preventDefault();
		ahoi_iframe_modal('phpinfo', ahoilion.phpinfo);
	});

	jQuery('#ahoibackups-rawbackuphistory').on('click', function(e) {
		e.preventDefault();
		ahoi_iframe_modal('rawbackuphistory', ahoilion.raw);
	});

ahoi_send_command('ping', null, function(data, response) {
		if ('success' == response && data != 'pong' && data.indexOf('pong')>=0) {
			jQuery('#ahoi-navtab-backups-content .ahoi-whitespace-warning').show();
			console.log("Ahoi Backups: Extra output warning: response (which should be just (string)'pong') follows.");
			console.log(data);
		}
	}, { json_parse: false, type: 'GET' });

	// Section: Plupload
	try {
		if (typeof ahoi_plupload_config !== 'undefined') {
			plupload_init();
		}
	} catch (err) {
		console.log(err);
	}
	
	function plupload_init() {
	
		// create the uploader and pass the config from above
		var uploader = new plupload.Uploader(ahoi_plupload_config);

		// checks if browser supports drag and drop upload, makes some css adjustments if necessary
		uploader.bind('Init', function(up) {
			var uploaddiv = jQuery('#plupload-upload-ui');
			
			if (up.features.dragdrop) {
				uploaddiv.addClass('drag-drop');
				jQuery('#drag-drop-area')
				.on('dragover.wp-uploader', function() {
 uploaddiv.addClass('drag-over'); })
				.on('dragleave.wp-uploader, drop.wp-uploader', function() {
 uploaddiv.removeClass('drag-over'); });
				
			} else {
				uploaddiv.removeClass('drag-drop');
				jQuery('#drag-drop-area').off('.wp-uploader');
			}
		});
					
		uploader.init();

		// a file was added in the queue
		uploader.bind('FilesAdded', function(up, files) {
			if ($('#ahoi-plupload-modal').is(':hidden')) {
				$('#ahoi-plupload-modal').slideToggle();
			}
		// var hundredmb = 100 * 1024 * 1024, max = parseInt(up.settings.max_file_size, 10);
		
		plupload.each(files, function(file) {
				// @codingStandardsIgnoreLine
				if (! /^backup_([\-0-9]{15})_.*_([0-9a-f]{12})-[\-a-z]+([0-9]+?)?(\.(zip|gz|gz\.crypt))?$/i.test(file.name) && ! /^log\.([0-9a-f]{12})\.txt$/.test(file.name)) {
					var accepted_file = false;
					for (var i = 0; i<ahoi_accept_archivename.length; i++) {
						if (ahoi_accept_archivename[i].test(file.name)) {
							var accepted_file = true;
						}
					}
					if (!accepted_file) {
						if (/\.(zip|tar|tar\.gz|tar\.bz2)$/i.test(file.name) || /\.sql(\.gz)?$/i.test(file.name)) {
							jQuery('#ahoi-message-modal-innards').html('<p><strong>'+file.name+"</strong></p> "+ahoilion.notarchive2);
							jQuery('#ahoi-message-modal').dialog('open');
						} else {
							alert(file.name+": "+ahoilion.notarchive);
						}
						uploader.removeFile(file);
						return;
					}
					}
			
				// a file was added, you may want to update your DOM here...
				jQuery('#filelist').append(
					'<div class="file" id="' + file.id + '"><b>' +
					file.name + '</b> (<span>' + plupload.formatSize(0) + '</span>/' + plupload.formatSize(file.size) + ') ' +
				'<div class="fileprogress"></div></div>');
		});
			
			up.refresh();
			up.start();
		});
			
		uploader.bind('UploadProgress', function(up, file) {
			jQuery('#' + file.id + " .fileprogress").width(file.percent + "%");
			jQuery('#' + file.id + " span").html(plupload.formatSize(parseInt(file.size * file.percent / 100)));

			if (file.size == file.loaded) {
				jQuery('#' + file.id).html('<div class="file" id="' + file.id + '"><b>' +
				file.name + '</b> (<span>' + plupload.formatSize(parseInt(file.size * file.percent / 100)) + '</span>/' + plupload.formatSize(file.size) + ') - ' + ahoilion.complete +
				'</div>'); // Removed <div class="fileprogress"></div> (just before closing </div>) to make clearer it's complete.
				jQuery('#' + file.id + " .fileprogress").width(file.percent + "%");
			}
		});

		uploader.bind('Error', function(up, error) {

			console.log(error);
			
			var err_makesure;
			if (error.code == "-200") {
				err_makesure = '\n'+ahoilion.makesure2;
			} else {
				err_makesure = ahoilion.makesure;
			}
			
			var msg = ahoilion.uploaderr+' (code '+error.code+') : '+error.message;
			
			if (error.hasOwnProperty('status') && error.status) {
				msg += ' ('+ahoilion.http_code+' '+error.status+')';
			}
			
			if (error.hasOwnProperty('response')) {
				console.log('Ahoi Backups: plupload error: '+error.response);
				if (error.response.length < 100) msg += ' '+ahoilion.error+' '+error.response+'\n';
			}
			
			msg += ' '+err_makesure;
			
			alert(msg);
		});

		// a file was uploaded
		uploader.bind('FileUploaded', function(up, file, response) {
			
			if (response.status == '200') {
				// this is your ajax response, update the DOM with it or something...
				try {
					resp = ahoi_parse_json(response.response);
					if (resp.e) {
						alert(ahoilion.uploaderror+" "+resp.e);
					} else if (resp.dm) {
						alert(resp.dm);
						ahoi_updatehistory(1, 0);
					} else if (resp.m) {
						ahoi_updatehistory(1, 0);
					} else {
						alert('Unknown server response: '+response.response);
					}
					
				} catch (err) {
					console.log(response);
					alert(ahoilion.jsonnotunderstood);
				}

			} else {
				alert('Unknown server response status: '+response.code);
				console.log(response);
			}

		});
	}

jQuery('#ahoi_activejobs_table').on('click', '.ahoi_jobinfo_delete', function(e) {
		e.preventDefault();
		var job_id = jQuery(this).data('jobid');
		if (job_id) {
			$(this).addClass('disabled');
			ahoi_activejobs_delete(job_id);
		} else {
			console.log("Ahoi Backups: A stop job link was clicked, but the Job ID could not be found");
		}
	});
	
	jQuery('#ahoi_activejobs_table, #ahoi_lastlogmessagerow, #ahoi-navtab-backups-content .ahoi_existing_backups').on('click', '.ahoi-log-link', function(e) {
		e.preventDefault();
		var file_id = jQuery(this).data('fileid');
		var job_id = jQuery(this).data('jobid');
		if (file_id) {
			ahoi_popuplog(file_id);
		} else if (job_id) {
			ahoi_popuplog(job_id);
		} else {
			console.log("Ahoi Backups: A log link was clicked, but the Job ID could not be found");
		}
	});
	
	function ahoi_restore_setup(entities, key, show_data) {
		ahoi_restore_setoptions(entities);
		if (key.toString().match(/^[0-9]+$/i)) jQuery('#ahoi_restore_timestamp').val(key);
		jQuery('.ahoi_restore_date').text(show_data);
		
		ahoi_restore_stage = 1;
		
		// jQuery('#ahoi-restore-modal').dialog('open');
		ahoi_restore_modal.open();
		ahoi_activejobs_update(true);
	}
	
	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', 'button.choose-components-button', function(e) {
		var entities = jQuery(this).data('entities');
		var backup_timestamp = jQuery(this).data('backup_timestamp');
		var show_data = jQuery(this).data('showdata');
		ahoi_restore_setup(entities, backup_timestamp, show_data);
	});

var ahoi_upload_modal_buttons = {};

	ahoi_upload_modal_buttons[ahoilion.uploadbutton] = function () {
		var key = jQuery('#ahoi_upload_timestamp').val();
		var nonce = jQuery('#ahoi_upload_nonce').val();
		var services = '';
		var send_list = false;
		
		jQuery('.ahoi_remote_storage_destination').each(function (index) {
			if (jQuery(this).is(':checked')) { send_list = true; }
		});

		if (!send_list) {
			jQuery('#ahoi-upload-modal-error').html(ahoilion.local_upload_error);
			return;
		} else {
			services = jQuery("input[name^='ahoi_remote_storage_destination_']").serializeArray();
		}

		jQuery(this).dialog("close");
		alert(ahoilion.local_upload_started);
		ahoi_send_command('upload_local_backup', {
			use_nonce: nonce,
			use_timestamp: key,
			services: services
		});

	};

	ahoi_upload_modal_buttons[ahoilion.cancel] = function () {
		jQuery(this).dialog("close");
	};

	jQuery("#ahoi-upload-modal").dialog({
		autoOpen: false, modal: true, resizeOnWindowResize: true, scrollWithViewport: true, resizeAccordingToViewport: true, useContentSize: false,
		open: function(event, ui) {
			$(this).parent().trigger('focus');
			$(this).dialog('option', 'width', 308);
			if (jQuery(window).height() > 460) {
				$(this).dialog('option', 'height', 318);
			} else if (jQuery(window).height() > 250 && jQuery(window).height() < 461) {
				$(this).dialog('option', 'height', 460);
			} else {
				$(this).dialog('option', 'height', jQuery(window).height() - 20);
			}
		},
		buttons: ahoi_upload_modal_buttons
	});

	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', 'button.ahoi-upload-link', function (e) {
		e.preventDefault();
		var nonce = jQuery(this).data('nonce').toString();
		var key = jQuery(this).data('key').toString();
		var services = jQuery(this).data('services').toString();
		if (nonce) {
			ahoi_upload(key, nonce, services);
		} else {
			console.log("Ahoi Backups: A upload link was clicked, but the Job ID could not be found");
		}
	});

	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', '.ahoi-load-more-backups', function (e) {
		e.preventDefault();
		var backup_count = parseInt(jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups .ahoi_existing_backups_row').length) + parseInt(ahoilion.existing_backups_limit);
		ahoi_updatehistory(0, 0, 0, backup_count);
	});

	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', '.ahoi-load-all-backups', function (e) {
		e.preventDefault();
		ahoi_updatehistory(0, 0, 0, 9999999);
	});

	/**
	 * Opens the dialog box for confirmation of where to upload the backup
	 *
	 * @param {string}  key        - The UNIX timestamp of the backup
	 * @param {string}  nonce      - The backup job ID
	 * @param {string}  services   - A list of services that have not been uploaded to yet
	 */
	function ahoi_upload(key, nonce, services) {
		jQuery('#ahoi_upload_timestamp').val(key);
		jQuery('#ahoi_upload_nonce').val(nonce);
		var services_array = services.split(",");
		jQuery('.ahoi_remote_storage_destination').each(function (index) {
			var name = jQuery(this).val();
			if (jQuery.inArray(name, services_array) == -1) {
				jQuery(this).prop('checked', false);
				jQuery(this).prop('disabled', true);
				var label = $(this).prop("labels");
				jQuery(label).find('span').show();
			}
		});
		jQuery('#ahoi-upload-modal').dialog('open');
	}
	
	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', '.ahoi-delete-link', function(e) {
		e.preventDefault();
		var hasremote = jQuery(this).data('hasremote');
		var nonce = jQuery(this).data('nonce').toString();
		var key = jQuery(this).data('key').toString();
		if (nonce) {
			ahoi_delete(key, nonce, hasremote);
		} else {
			console.log("Ahoi Backups: A delete link was clicked, but the Job ID could not be found");
		}
	});
	
	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('click', 'button.ahoi_download_button', function(e) {
		e.preventDefault();
		var base = 'uddlstatus_';
		var backup_timestamp = jQuery(this).data('backup_timestamp');
		var what = jQuery(this).data('what');
		var whicharea = '.ahoi_downloadstatus';
		var set_contents = jQuery(this).data('set_contents');
		var prettydate = jQuery(this).data('prettydate');
		var async = true;
		ahoi_downloader(base, backup_timestamp, what, whicharea, set_contents, prettydate, async);
	});
	
	jQuery('#ahoi-navtab-backups-content .ahoi_existing_backups').on('dblclick', '.ahoi_existingbackup_date', function (e) {
		e.preventDefault();
		var nonce = jQuery(this).data('nonce').toString();
		var timestamp = jQuery(this).data('timestamp').toString();
		ahoi_send_command('rawbackup_history', { timestamp: timestamp, nonce: nonce }, function (response) {
			if (response.hasOwnProperty('rawbackup')) {
				var textArea = document.createElement('textarea');
				textArea.innerHTML = response.rawbackup;
				ahoi_html_modal(textArea.value, ahoilion.raw, 780, 500);
			} else {
				ahoi_html_modal(ahoilion.jsonnotunderstood, ahoilion.raw, 780, 500);
			}
		}, { type: 'POST' });

		ahoi_html_modal('<p><span class="spinner is-active ahoi-spinner"></span> '+ ahoilion.loading +'</p>', ahoilion.raw, 780, 500);
	});

	jQuery('.ahoimessage.admin-warning-litespeed').on('click', '.notice-dismiss', function(e) {
		e.preventDefault();
		ahoi_send_command('dismiss_admin_warning_litespeed');
	});
	jQuery('.ahoimessage.admin-warning-pclzip').on('click', '.notice-dismiss', function(e) {
		e.preventDefault();
		ahoi_send_command('dismiss_admin_warning_pclzip');
	});
	
	function apply_search_on_db_size() {
		var value = jQuery('.db-search').val().toLowerCase();
		jQuery(".db-size-content tr").filter(function() {
			jQuery(this).toggle(jQuery(this).text().toLowerCase().indexOf(value) > -1)
		});
	}

	jQuery('#db_size.advanced_tools_button, .db-size-refresh').on('click', function(e) {
		e.preventDefault();

		var $total_size = jQuery('.advanced_settings_content .advanced_tools.db_size .total-size');
		var $table_body = jQuery('.advanced_settings_content .advanced_tools.db_size tbody.db-size-content');

		// trigger the ajax from the 'Database size' menu only for the first time
		if (jQuery(this).hasClass('advanced_tools_button') && '' != $table_body.html()) { return; }
		
		$table_body.html('');

		ahoi_send_command('db_size', 1, function (response) {
			$total_size.html(response.size);
			var html = '';
			$.each(response.tables, function(i, table) {
			html += '<tr>' +
						'<td>' + table.name + '</td>' +
						'<td>' + table.records + '</td>' +
						'<td>' + convert_numeric_size_to_text(table.data_length) + '</td>' +
						'<td>' + convert_numeric_size_to_text(table.index_length) + '</td>' +
						'<td>' + table.type + '</td>' +
					'</tr>';
			});
			$table_body.html(html);
			apply_search_on_db_size();
		});
	});

	jQuery('.advanced_tools_button').on('click', function(e) {
		e.preventDefault();
		jQuery('.advanced_tools_button').removeClass('current');
		jQuery(this).addClass('current');
		jQuery('.advanced_settings_content .advanced_tools').hide().filter('.' + this.id).show();
	});

	jQuery('.advanced_tools.total_size').on('click', 'a.count', function(e) {
		e.preventDefault();
		ahoibackups_diskspace_entity(jQuery(this).data('type'));
	});

	jQuery('.db-search').on('input', function() {
		apply_search_on_db_size();
	});

	jQuery('.db-search-clear').on('click', function(e) {
		e.preventDefault();
		jQuery('.db-search').val('');
		apply_search_on_db_size();
	});

	jQuery('.ahoi_restore_main').on('click', 'button#ahoi_restore_abort', function(e) {
		e.preventDefault();
		jQuery('#ahoi_restore_continue_action').val('ahoi_restore_abort');
		jQuery(this).parent('form').trigger('submit');
	});

	jQuery('#cron_events.advanced_tools_button').on('click', function(e) {
		e.preventDefault();

		var $table_body = jQuery('.advanced_settings_content .advanced_tools.cron_events tbody');
		$table_body.html('');

		ahoi_send_command('get_cron_events', 1, function (response) {
			$.each(response, function(index, item) {

				$table_body.append($('<tr>').append(
					$('<td>').text(item.hook),
					$('<td>').text(item.name)
				));
				if (item.overdue) {
					$table_body.find('tr:last').append('<td><span></span><br><span class="dashicons dashicons-warning ahoi-warning" aria-hidden="true"></span> <span></span></td>');
				} else {
					$table_body.find('tr:last').append('<td><span></span><br><span></span></td>');
				}
				$table_body.find('tr:last td:last span').not('.dashicons').first().text(item.time);
				$table_body.find('tr:last td:last span').last().text(item.interval);
			});
		});
	});

});

jQuery(function($) {

	// Mark a backup as always keep (do not delete)
	$('#ahoi-iframe-modal').on('change', '#always_keep_this_backup', function() {
		var backup_key = $(this).data('backup_key');
		var params = {
			backup_key: backup_key,
			always_keep: $(this).is(':checked') ? 1 : 0,
		};
		ahoi_send_command('always_keep_this_backup', params, function(resp) {
			if (resp.hasOwnProperty('rawbackup')) {
				jQuery('#ahoi-iframe-modal').dialog('close');
				jQuery('.ahoi_existing_backups_row_'+backup_key+' .ahoi_existingbackup_date').data('rawbackup', resp.rawbackup);
				ahoi_html_modal(jQuery('.ahoi_existing_backups_row_'+backup_key+' .ahoi_existingbackup_date').data('rawbackup'), ahoilion.raw, 780, 500);
			}
		});
	});
});

// Save/Export/Import settings via AJAX
jQuery(function($) {

	// When inclusion options for file entities in the settings tab, reflect that in the "Backup Now" dialog, to prevent unexpected surprises
	$('#ahoi-navtab-settings-content input.ahoi_include_entity').on('change', function(e) {
		var event_target = $(this).attr('id');
		var checked = $(this).is(':checked');
		var backup_target = '#backupnow_files_'+event_target;
		$(backup_target).prop('checked', checked);
	});

	$('#ahoibackups-settings-save').on('click', function(e) {
		e.preventDefault();
		var $button = $(this).prop('disabled', true);
		var $spinner = $button.siblings('.spinner').addClass('is-active');
		var finished = function() {
			$button.prop('disabled', false);
			$spinner.removeClass('is-active');
		};
		
		var form_data = gather_ahoi_settings();
		// POST the settings back to the AJAX handler
		ahoi_send_command('savesettings', {
			settings: form_data,
			ahoibackups_version: ahoilion.ahoibackups_version
		}, function(resp, status, response) {
			// Add page updates etc based on response
			var result = ahoi_handle_page_updates(resp, response);
			finished();
			if (!result.hasOwnProperty('saved') || !result.saved) return;
			ahoi_settings_form_changed = false;
			// Reload, so that the Google Drive connection status reflects the saved settings
			window.location.href = ahoilion.page_url + '&tab=settings&ahoi_saved=1';
		}, { action: 'ahoi_savesettings', error_callback: function(response, status, error_code, resp) {
				finished();
				if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
				console.error(resp.fatal_error_message);
				alert(resp.fatal_error_message);
				} else {
				var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
				console.log(error_message);
				alert(error_message);
				console.log(response);
				}
			}, nonce: ahoibackups_settings_nonce});
	});

	$('#ahoibackups-settings-export').on('click', function() {
		ahoi_send_command('export_settings', null, function(settings) {
			var date_now = new Date();
			var contents = JSON.stringify({
				version: '1',
				epoch_date: date_now.getTime(),
				local_date: date_now.toLocaleString(),
				network_site_url: ahoilion.network_site_url,
				data: settings
			});
			var link = document.body.appendChild(document.createElement('a'));
			link.download = ahoilion.export_settings_file_name;
			link.href = URL.createObjectURL(new Blob([contents], { type: 'application/json' }));
			link.click();
			URL.revokeObjectURL(link.href);
			link.remove();
		});
	});

	var $import_button = $('#ahoibackups-settings-import');
	$import_button.on('click', function() {
		var files = document.getElementById('import_settings').files;
		if (0 == files.length) {
			alert(ahoilion.import_select_file);
			return;
		}
		import_busy(true);
		var reader = new FileReader();
		reader.onload = function() {
			import_settings(this.result);
		};
		reader.readAsText(files[0]);
	});

	function import_busy(busy) {
		$import_button.prop('disabled', busy).siblings('.spinner').toggleClass('is-active', busy);
	}

	function import_settings(ahoi_file_result) {
		var parsed;
		try {
			parsed = ahoi_parse_json(ahoi_file_result);
		} catch (e) {
			import_busy(false);
			jQuery('#import_settings').val('');
			console.log(ahoi_file_result);
			console.log(e);
			alert(ahoilion.import_invalid_json_file);
			return;
		}
		if (window.confirm(ahoilion.importing_data_from + ' ' + parsed['network_site_url'] + "\n" + ahoilion.exported_on + ' ' + parsed['local_date'] + "\n" + ahoilion.continue_import)) {
			// GET the settings back to the AJAX handler
			var stringified = JSON.stringify(parsed['data']);
			ahoi_send_command('importsettings', {
				settings: stringified,
				ahoibackups_version: ahoilion.ahoibackups_version,
			}, function(decoded_response, status, response) {
				var resp = ahoi_handle_page_updates(decoded_response);
				if (!resp.hasOwnProperty('saved') || resp.saved) {
					// Prevent the user being told they have unsaved settings
					ahoi_settings_form_changed = false;
					// Add page updates etc based on response
					location.replace(ahoilion.ahoi_settings_url);
				} else {
					import_busy(false);
					if (resp.hasOwnProperty('error_message') && resp.error_message) {
						alert(resp.error_message);
					}
				}
			}, { action: 'ahoi_importsettings', nonce: ahoibackups_settings_nonce, error_callback: function(response, status, error_code, resp) {
					import_busy(false);
					if (typeof resp !== 'undefined' && resp.hasOwnProperty('fatal_error')) {
					console.error(resp.fatal_error_message);
					alert(resp.fatal_error_message);
					} else {
					var error_message = "ahoi_send_command: error: "+status+" ("+error_code+")";
					console.log(error_message);
					console.log(response);
					alert(error_message);
						
					}
				}
			 });
		} else {
			import_busy(false);
		}
	}
	
	/**
	 * Retrieve the current settings from the DOM
	 *
	 * @returns String
	 */
	function gather_ahoi_settings() {

		var form_data = $("#ahoi-navtab-settings-content form").find("input, textarea, select").serialize();

		// include unchecked checkboxes. user filter to only include unchecked boxes.
		$.each($('#ahoi-navtab-settings-content form input[type=checkbox]')
			.filter(function(idx) {
			return $(this).prop('checked') == false
			}),
			function(idx, el) {
				// attach matched element names to the form_data with chosen value.
				var empty_val = '0';
				form_data += '&' + $(el).attr('name') + '=' + empty_val;
			}
		);

		return form_data;
	}
	
	/**
	 * Method to parse the response from the backend and update the page with the returned content or display error messages if failed
	 *
	 * @param {array}  resp     - the JSON-decoded response containing information to update the settings page with
	 * @param {string} response - the JSON-encoded response containing information to update the settings page with
	 *
	 * @return {object} - the decoded response (empty if decoding was not successful)
	 */
	function ahoi_handle_page_updates(resp, response) {
					
		try {
			var messages = resp.messages;
			// var debug = resp.changed.updraft_debug_mode;
			
			// If backup dir is not writable, change the text, and grey out the 'Backup Now' button
			var backup_dir_writable = resp.backup_dir.writable;
			var backup_dir_message = resp.backup_dir.message;
			var backup_button_title = resp.backup_dir.button_title;
		} catch (e) {
			console.log(e);
			console.log(response);
			alert(ahoilion.jsonnotunderstood);
			import_busy(false);
			return {};
		}
		
		if (resp.hasOwnProperty('changed')) {
			for (prop in resp.changed) {
				if ('object' === typeof resp.changed[prop]) {
					for (innerprop in resp.changed[prop]) {
						if (!$("[name='"+innerprop+"']").is(':checkbox')) {
							$("[name='"+prop+"["+innerprop+"]']").val(resp.changed[prop][innerprop]);
						}
					}
				} else {
					if (!$("[name='"+prop+"']").is(':checkbox')) {
						$("[name='"+prop+"']").val(resp.changed[prop]);
					}
				}
			}
		}
		
		$('#ahoi_writable_mess').html(backup_dir_message);
		
		if (false == backup_dir_writable) {
			$('#ahoi-backupnow-button').attr('disabled', 'disabled');
			$('#ahoi-backupnow-button').attr('title', backup_button_title);
			$('.backupdirrow').css('display', 'table-row');
		} else {
			$('#ahoi-backupnow-button').prop('disabled', false);
			$('#ahoi-backupnow-button').removeAttr('title');
			// $('.backupdirrow').hide();
		}

		if (resp.hasOwnProperty('updraft_include_more_path')) {
			$('#backupnow_includefiles_moreoptions').html(resp.updraft_include_more_path);
		}

		if (resp.hasOwnProperty('backup_now_message')) { $('#backupnow_remote_container').html(resp.backup_now_message); }
		
		// Move from 2 to 1
		$('.ahoimessage').remove();
		
		$('#ahoi_backup_started').before(resp.messages);

		$('#ahoi-next-files-backup-inner').html(resp.files_scheduled);
		$('#ahoi-next-database-backup-inner').html(resp.database_scheduled);
		
		return resp;
		
	}
});

// For When character set and collate both are unsupported at restoration time and if user change anyone substitution dropdown from both, Other substitution select box value should be change respectively.
jQuery(function($) {
	jQuery('#ahoi-restore-modal').on('change', '#ahoi_restorer_charset', function(e) {
		if ($('#ahoi_restorer_charset').length && $('#ahoi_restorer_collate').length && $('#collate_change_on_charset_selection_data').length) {
			var ahoi_restorer_charset = $('#ahoi_restorer_charset').val();
			// For only show collate which are related to charset
			$('#ahoi_restorer_collate option').show();
			$('#ahoi_restorer_collate option[data-charset!='+ahoi_restorer_charset+']').hide();
			ahoi_send_command('collate_change_on_charset_selection', {
				collate_change_on_charset_selection_data: $('#collate_change_on_charset_selection_data').val(),
				ahoi_restorer_charset: ahoi_restorer_charset,
				ahoi_restorer_collate: $('#ahoi_restorer_collate').val(),
			}, function(response) {
				if (response.hasOwnProperty('is_action_required') && 1 == response.is_action_required && response.hasOwnProperty('similar_type_collate')) {
					$('#ahoi_restorer_collate').val(response.similar_type_collate);
				}
			});
		}
	});

	jQuery('#ahoi-restore-modal').on('click', '#ahoibackups_restore_tables_showmoreoptions', function(e) {
		e.preventDefault();
		jQuery('.ahoibackups_restore_tables_options_container').toggle();
	});

jQuery('#ahoi-restore-modal').on('click', '.ahoi-select-all-tables', function(e) {
		e.preventDefault();
		jQuery('.ahoi_restore_tables_options:not(:disabled)').prop('checked', true);
	});

	jQuery('#ahoi-restore-modal').on('click', '.ahoi-deselect-all-tables', function(e) {
		e.preventDefault();
		jQuery('.ahoi_restore_tables_options:not(:disabled)').prop('checked', false);
	});

	var last_checked = null;

	jQuery('#ahoi-restore-modal').on('click', '.ahoi_restore_tables_options', function(e) {
		if (!last_checked) {
			last_checked = this;
			return;
		}
	
		if (e.shiftKey) {
			var start = jQuery('.ahoi_restore_tables_options').index(this);
			var end = jQuery('.ahoi_restore_tables_options').index(last_checked);
	
			jQuery('.ahoi_restore_tables_options').slice(Math.min(start, end), Math.max(start, end)+1).prop('checked', last_checked.checked);
	
		}
	
		last_checked = this;
	});

var heartbeat_last_parameters = {};
	
	$(document).on('heartbeat-send', function(event, heartbeat_data) {
		heartbeat_last_parameters = ahoi_poll_get_parameters();
		heartbeat_data.ahoibackups = heartbeat_last_parameters;
	});

	$(document).on('heartbeat-tick', function(event, heartbeat_data) {
		if (null === heartbeat_data || !heartbeat_data.hasOwnProperty('ahoibackups') || null == heartbeat_data.ahoibackups) return;
		var resp = heartbeat_data.ahoibackups;
		var response_raw = JSON.stringify(resp);
		// We do somewhat assume that there can't be overlapping heartbeat calls - they should be far enough apart to make that very unlikely (and even if it happened, it is unlikely to cause any trouble)
		ahoi_process_status_check(resp, response_raw, heartbeat_last_parameters);
		if (!heartbeat_data.ahoibackups.hasOwnProperty('time_now')) return;
		// Set the 'Time Now' status in the UI to the current time
		jQuery('body.settings_page_ahoibackups #ahoi-navtab-backups-content .ahoi_time_now_wrapper .ahoi_time_now').empty().html(heartbeat_data.ahoibackups.time_now);
	});
});

/**
 * Process a status check result
 *
 * @param {Object} resp				   - the response after being parsed
 * @param {String} response_raw		   - the raw response
 * @param {Object} original_parameters - the original parameters used to make the check
 *
 * @returns {void}
 */
function ahoi_process_status_check(resp, response_raw, original_parameters) {
	
	if (resp.hasOwnProperty('fatal_error')) {
		console.error(resp.fatal_error_message);
		if (true === ahoibackups_activejobs_list_fatal_error_alert) {
			ahoibackups_activejobs_list_fatal_error_alert = false;
			alert(this.alert_done + ' ' +resp.fatal_error_message);
		}
		return;
	}
	
	try {
		if (resp.hasOwnProperty('l')) {
			if (resp.l) {
				jQuery('#ahoi_lastlogmessagerow').show();
				jQuery('#ahoi_lastlogcontainer').html(resp.l);
			} else {
				jQuery('#ahoi_lastlogmessagerow').hide();
				jQuery('#ahoi_lastlogcontainer').html('('+ahoilion.nothing_yet_logged+')');
			}
		}

		var lastactivity = -1;

		// Requested start of backup text
		var requeststart_el = jQuery('.ahoi_requeststart');
		if (resp.j && requeststart_el.length && requeststart_el.data('remove')) {
			requeststart_el.remove();
		}

		// Parse response to add classes before inserting it, to avoid unwanted artifacts
		var $list_prepare = jQuery(resp.j);
		$list_prepare.find('.ahoi_jobtimings').each(function(ind, element) {
			var $el = jQuery(element);
			if ($el.data('jobid')) {
				var jobid = $el.data('jobid');
				var job_row = $el.closest('.ahoi_row');
				if (ahoi_aborted_jobs[jobid]) {
					job_row.hide();
				}
			}
		});

		jQuery('#ahoi_activejobsrow').html($list_prepare);

		jQuery('#ahoi_activejobsrow .ahoi_jobtimings').each(function(ind, element) {
			var $el = jQuery(element);
			// lastactivity, nextresumption, nextresumptionafter
			if ($el.data('lastactivity') && $el.data('jobid')) {
				var jobid = $el.data('jobid');
				var new_lastactivity = $el.data('lastactivity');
				if (lastactivity == -1 || new_lastactivity < lastactivity) { lastactivity = new_lastactivity; }
				var nextresumptionafter = $el.data('nextresumptionafter');
				var nextresumption = $el.data('nextresumption');

				// Milliseconds
				timenow = (new Date).getTime();
				if (new_lastactivity > 50 && nextresumption >0 && nextresumptionafter < -30 && timenow > ahoi_last_forced_when+100000 && (ahoi_last_forced_jobid != jobid || nextresumption != ahoi_last_forced_resumption)) {
					ahoi_last_forced_resumption = nextresumption;
					ahoi_last_forced_jobid = jobid;
					ahoi_last_forced_when = timenow;
					console.log('Ahoi Backups: force resumption: job_id='+jobid+', resumption='+nextresumption);
					ahoi_send_command('forcescheduledresumption', {
						resumption: nextresumption,
						job_id: jobid
					}, function(response) {
						console.log(response);
					}, { json_parse: false, alert_on_error: false });
				}
			}
		});
		
		timenow = (new Date).getTime();
		ahoi_activejobs_nextupdate = timenow + 180000;
		// More rapid updates needed if a) we are on the main console, or b) a downloader is open (which can only happen on the restore console)
		if ((ahoi_page_is_visible == 1 && 'backups' == ahoi_console_focussed_tab)) {
			if (lastactivity > -1) {
				if (lastactivity < 5) {
					ahoi_activejobs_nextupdate = timenow + 1750;
				} else {
					ahoi_activejobs_nextupdate = timenow + 5000;
				}
			} else if (lastlog_lastdata == response_raw) {
				ahoi_activejobs_nextupdate = timenow + 7500;
			} else {
				ahoi_activejobs_nextupdate = timenow + 1750;
			}
		}

		lastlog_lastdata = response_raw;
		
		if (resp.j != null && resp.j != '') {
			jQuery('#ahoi_activejobsrow').show();
			if ('' == lastlog_jobs) {
				setTimeout(function() {
					jQuery('#ahoi_backup_started').slideUp();}, 3500);
			}

			// detect manual backup
			if (original_parameters.hasOwnProperty('thisjobonly') && ahoi_backupnow_nonce && original_parameters.thisjobonly === ahoi_backupnow_nonce) {
				jQuery('.ahoi_requeststart').remove();

				var thisjob = jQuery('#ahoi-jobid-'+ahoi_backupnow_nonce);
				// detect manual backup end
				if (thisjob.is('.ahoi_finished')) {
					// reset current job vars
					ahoi_activejobslist_backupnownonce_only = 0;
					// Aborted jobs
					if (ahoi_aborted_jobs[ahoi_backupnow_nonce]) {
						// remove deleted job from deleted jobs list
						ahoi_aborted_jobs = ahoi_aborted_jobs.filter(function(val, index) {
							return val != ahoi_backupnow_nonce;
						});
					} else {

						ahoi_show_notice(ahoilion.backup_complete, 'success');
					}
					ahoi_backupnow_nonce = '';
					// Force fetch active jobs
					ahoi_activejobs_update(true);

				}
			}
		} else {
			if (!jQuery('#ahoi_activejobsrow').is(':hidden')) {
				// Backup has now apparently finished - hide the row. If using this for detecting a finished job, be aware that it may never have shown in the first place - so you'll need more than this.
				if (typeof lastbackup_laststatus != 'undefined') { ahoi_showlastbackup(); }
				ahoi_updatehistory(0, 0);
				jQuery('#ahoi_activejobsrow').hide();
			}
		}
		lastlog_jobs = resp.j;
		
		// Download status
		if (resp.ds != null && resp.ds != '') {
			ahoi_downloader_status_update(resp.ds, response_raw);
		}

		if (resp.u != null && resp.u != '' && jQuery("#ahoi-poplog").dialog("isOpen")) {
			var log_append_array = resp.u;
			if (log_append_array.nonce == ahoi_poplog_log_nonce) {
				ahoi_poplog_log_pointer = log_append_array.pointer;
				if (log_append_array.log != null && log_append_array.log != '') {
					var oldscroll = jQuery('#ahoi-poplog').scrollTop();
					jQuery('#ahoi-poplog-content').append(log_append_array.log);
					if (ahoi_poplog_lastscroll == oldscroll || ahoi_poplog_lastscroll == -1) {
						jQuery('#ahoi-poplog').scrollTop(jQuery('#ahoi-poplog-content').prop("scrollHeight"));
						ahoi_poplog_lastscroll = jQuery('#ahoi-poplog').scrollTop();
					}
				}
			}
		}
	} catch (err) {
		console.log(ahoilion.unexpectedresponse+' '+response_raw);
		console.log(err);
	}
}

