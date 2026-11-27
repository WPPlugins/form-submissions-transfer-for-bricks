/**
 * Form Submissions Transfer for Bricks — admin UI.
 */
(function () {
	'use strict';

	var config = window.obfstAdmin || {};
	var i18n = config.i18n || {};
	var FORM_ID_RE = /^[a-z0-9]{6}$/i;

	var fileInput = document.getElementById('obfst-package');
	var mapTable = document.getElementById('obfst-map-table');
	var mapBody = document.getElementById('obfst-map-body');
	var mapEmpty = document.getElementById('obfst-map-empty');
	var meta = document.getElementById('obfst-package-meta');
	var warnBox = document.getElementById('obfst-package-warnings');
	var form = document.getElementById('obfst-import-form');
	var checkAll = document.getElementById('obfst-check-all');
	var localForms = Array.isArray(config.forms) ? config.forms : [];

	if (checkAll) {
		checkAll.addEventListener('change', function () {
			document.querySelectorAll('input[name="form_ids[]"]').forEach(function (el) {
				el.checked = checkAll.checked;
			});
		});
	}

	if (!fileInput || !mapBody || !form) {
		return;
	}

	function normLabel(s) {
		return String(s || '')
			.trim()
			.toLowerCase()
			.replace(/\s+/g, ' ');
	}

	function formById(id) {
		for (var i = 0; i < localForms.length; i++) {
			if (localForms[i].form_id === id) {
				return localForms[i];
			}
		}
		return null;
	}

	function optionLabel(f) {
		var bits = [];
		if (f.submission_title) {
			bits.push(f.submission_title);
		} else {
			bits.push(i18n.missingTitle || '(missing save submission title)');
		}
		bits.push('[' + f.form_id + ']');
		if (!f.save_submission) {
			bits.push(i18n.saveOff || '— Save submissions OFF');
		} else if (!f.submission_title) {
			bits.push(i18n.missingFormName || '— missing Form name');
		}
		if (f.entries) {
			bits.push('— ' + f.entries + ' ' + (i18n.existing || 'existing'));
		}
		return bits.join(' ');
	}

	function findAutoMatch(sourceFormId, sourceLabel) {
		var sourceNorm = normLabel(sourceLabel);
		var byTitleReady = null;
		var byIdReady = null;

		localForms.forEach(function (f) {
			if (!f.import_ready) {
				return;
			}
			if (f.form_id === sourceFormId) {
				byIdReady = f.form_id;
			}
			if (!byTitleReady && sourceNorm && normLabel(f.submission_title) === sourceNorm) {
				byTitleReady = f.form_id;
			}
		});

		return byTitleReady || byIdReady || '';
	}

	function buildSelect(sourceFormId, sourceLabel) {
		var select = document.createElement('select');
		select.name = 'form_id_map[' + sourceFormId + ']';
		select.className = 'obfst-target-select';
		select.dataset.sourceForm = sourceFormId;

		var skip = document.createElement('option');
		skip.value = '__skip__';
		skip.textContent = i18n.skip || '— Skip (do not import) —';
		select.appendChild(skip);

		var placeholder = document.createElement('option');
		placeholder.value = '';
		placeholder.textContent = i18n.selectTarget || '— Select target form —';
		select.appendChild(placeholder);

		localForms.forEach(function (f) {
			var opt = document.createElement('option');
			opt.value = f.form_id;
			opt.textContent = optionLabel(f);
			opt.dataset.importReady = f.import_ready ? '1' : '0';
			if (!f.import_ready) {
				opt.className = 'obfst-option-not-ready';
			}
			select.appendChild(opt);
		});

		var custom = document.createElement('option');
		custom.value = '__custom__';
		custom.textContent = i18n.otherFormId || 'Other form ID…';
		select.appendChild(custom);

		select.value = findAutoMatch(sourceFormId, sourceLabel) || '';
		return select;
	}

	function packageEntryCount(f) {
		if (f.count != null) {
			return Number(f.count) || 0;
		}
		if (f.submissions && f.submissions.length) {
			return f.submissions.length;
		}
		return 0;
	}

	function currentTargetId(select) {
		var targetId = select ? select.value : '';
		if (targetId === '__custom__') {
			var inp = select.parentNode.querySelector('input[name^="form_id_map["]');
			targetId = inp ? inp.value : '';
		}
		return targetId;
	}

	function updatePackageWarnings(pkg) {
		if (!warnBox) {
			return;
		}
		warnBox.hidden = true;
		warnBox.innerHTML = '';
		if (!pkg || !pkg.forms) {
			return;
		}

		var lines = [];
		pkg.forms.forEach(function (f) {
			var count = packageEntryCount(f);
			if (count < 1) {
				return;
			}
			var label = f.label || f.form_id;
			var select = mapBody.querySelector('select[data-source-form="' + f.form_id + '"]');
			var targetId = currentTargetId(select);

			if (!targetId || targetId === '__skip__') {
				lines.push(
					'"' +
						label +
						'" [' +
						f.form_id +
						'] — ' +
						count +
						' ' +
						(i18n.entries || 'entries:') +
						' ' +
						(i18n.noTarget || 'no import-ready target selected.')
				);
				return;
			}

			var target = formById(targetId);
			if (!target) {
				lines.push(
					'"' +
						label +
						'" → [' +
						targetId +
						']: ' +
						(i18n.targetNotFound || 'destination form not found.')
				);
				return;
			}

			if (!target.import_ready) {
				var why = [];
				if (!target.save_submission) {
					why.push(i18n.saveOffShort || 'Save form submissions OFF');
				}
				if (!target.submission_title) {
					why.push(i18n.missingTitleShort || 'missing Form name / save submission title');
				}
				lines.push('"' + label + '" → [' + targetId + ']: ' + why.join('; ') + '.');
			}
		});

		if (!lines.length) {
			return;
		}

		var title = document.createElement('p');
		var strong = document.createElement('strong');
		strong.textContent = i18n.packageAttention || 'Package forms that need attention before import:';
		title.appendChild(strong);
		warnBox.appendChild(title);

		var ul = document.createElement('ul');
		ul.className = 'obfst-list';
		lines.forEach(function (line) {
			var li = document.createElement('li');
			li.textContent = line;
			ul.appendChild(li);
		});
		warnBox.appendChild(ul);
		warnBox.hidden = false;
	}

	function renderPackage(pkg) {
		mapBody.innerHTML = '';
		if (!pkg || !pkg.forms || !pkg.forms.length) {
			mapTable.hidden = true;
			mapEmpty.hidden = false;
			meta.textContent = '';
			if (warnBox) {
				warnBox.hidden = true;
				warnBox.innerHTML = '';
			}
			return;
		}

		meta.textContent =
			(i18n.fromSite || 'From') +
			' ' +
			(pkg.site_url || 'unknown') +
			' — ' +
			(pkg.total || 0) +
			' ' +
			(i18n.submissions || 'submission(s).');
		mapEmpty.hidden = true;
		mapTable.hidden = false;

		pkg.forms.forEach(function (f) {
			var tr = document.createElement('tr');

			var tdFrom = document.createElement('td');
			var source = document.createElement('div');
			source.className = 'obfst-source';
			var icon = document.createElement('span');
			icon.className = 'obfst-source__icon dashicons dashicons-feedback';
			icon.setAttribute('aria-hidden', 'true');
			var text = document.createElement('span');
			text.className = 'obfst-source__text';
			var strong = document.createElement('strong');
			strong.textContent = f.label || f.form_id;
			var code = document.createElement('code');
			code.textContent = f.form_id;
			text.appendChild(strong);
			text.appendChild(code);
			source.appendChild(icon);
			source.appendChild(text);
			tdFrom.appendChild(source);

			var tdCount = document.createElement('td');
			tdCount.className = 'obfst-col-num';
			var badge = document.createElement('span');
			badge.className = 'obfst-badge obfst-badge--lg';
			badge.textContent = String(packageEntryCount(f));
			tdCount.appendChild(badge);

			var tdTarget = document.createElement('td');
			var select = buildSelect(f.form_id, f.label || '');
			var matchHint = document.createElement('p');
			matchHint.className = 'obfst-match';

			function updateMatchHint() {
				var val = currentTargetId(select);
				var target = formById(val);
				matchHint.className = 'obfst-match';
				if (val === '__skip__') {
					matchHint.textContent = i18n.hintSkip || 'This form will not be imported.';
					matchHint.className += ' obfst-match--muted';
				} else if (!val) {
					matchHint.textContent = i18n.hintNone || 'Choose a destination form.';
					matchHint.className += ' obfst-match--warn';
				} else if (target && target.import_ready) {
					matchHint.textContent =
						normLabel(target.submission_title) === normLabel(f.label)
							? i18n.hintTitle || 'Matched by Save submission title.'
							: i18n.hintReady || 'Ready to receive imports.';
					matchHint.className += ' obfst-match--ok';
				} else if (target) {
					matchHint.textContent = i18n.hintNotReady || 'This form cannot receive imports yet.';
					matchHint.className += ' obfst-match--warn';
				} else {
					matchHint.textContent = '';
				}
			}
			var customWrap = document.createElement('div');
			customWrap.className = 'obfst-custom-wrap';
			customWrap.hidden = true;

			var customInput = document.createElement('input');
			customInput.type = 'text';
			customInput.className = 'regular-text';
			customInput.placeholder = i18n.customPlaceholder || 'e.g. abc123';
			customInput.pattern = '[A-Za-z0-9]{6}';
			customWrap.appendChild(customInput);

			function onTargetChange() {
				if (select.value === '__custom__') {
					customWrap.hidden = false;
					customInput.required = true;
					customInput.name = 'form_id_map[' + f.form_id + ']';
					select.removeAttribute('name');
				} else {
					customWrap.hidden = true;
					customInput.required = false;
					customInput.removeAttribute('name');
					customInput.value = '';
					select.name = 'form_id_map[' + f.form_id + ']';
				}
				updateMatchHint();
				updatePackageWarnings(pkg);
			}

			select.addEventListener('change', onTargetChange);
			customInput.addEventListener('input', function () {
				updateMatchHint();
				updatePackageWarnings(pkg);
			});

			tdTarget.appendChild(select);
			tdTarget.appendChild(customWrap);
			tdTarget.appendChild(matchHint);
			updateMatchHint();

			tr.appendChild(tdFrom);
			tr.appendChild(tdCount);
			tr.appendChild(tdTarget);
			mapBody.appendChild(tr);
		});

		updatePackageWarnings(pkg);
	}

	var fileName = document.getElementById('obfst-file-name');
	var dropzone = fileInput.closest('.obfst-dropzone');
	var defaultFileName = fileName ? fileName.textContent : '';
	var defaultMeta = meta.textContent;

	function setDropzoneState(state) {
		if (!dropzone) {
			return;
		}
		dropzone.classList.remove('is-loaded', 'is-invalid');
		if (state) {
			dropzone.classList.add(state);
		}
	}

	fileInput.addEventListener('change', function () {
		var file = fileInput.files && fileInput.files[0];
		if (!file) {
			renderPackage(null);
			setDropzoneState('');
			if (fileName) {
				fileName.textContent = defaultFileName;
			}
			meta.textContent = defaultMeta;
			return;
		}
		if (fileName) {
			fileName.textContent = file.name;
		}
		var reader = new FileReader();
		reader.onload = function () {
			try {
				var pkg = JSON.parse(String(reader.result || ''));
				var formats = {
					'olive-bricks-form-submissions': true,
					'bricks-form-submissions': true,
					'pert-bricks-form-submissions': true
				};
				if (!pkg || !formats[pkg.format] || !Array.isArray(pkg.forms)) {
					throw new Error('Invalid package format');
				}
				// IDs end up in CSS selectors and field names; drop anything malformed.
				pkg.forms = pkg.forms.filter(function (f) {
					return f && typeof f.form_id === 'string' && FORM_ID_RE.test(f.form_id);
				});
				renderPackage(pkg);
				setDropzoneState('is-loaded');
			} catch (err) {
				renderPackage(null);
				setDropzoneState('is-invalid');
				meta.textContent = i18n.invalidPackage || 'Could not read package.';
			}
		};
		reader.readAsText(file);
	});

	var replaceWrap = document.getElementById('obfst-replace-confirm-wrap');
	var replaceCheck = document.getElementById('obfst-confirm-replace');
	var modeRadios = form.querySelectorAll('input[name="mode"]');

	function syncReplaceConfirm() {
		var replaceOn = false;
		modeRadios.forEach(function (radio) {
			if (radio.checked && radio.value === 'replace_form') {
				replaceOn = true;
			}
		});
		if (replaceWrap) {
			replaceWrap.hidden = !replaceOn;
		}
		if (replaceCheck && !replaceOn) {
			replaceCheck.checked = false;
		}
	}

	modeRadios.forEach(function (radio) {
		radio.addEventListener('change', syncReplaceConfirm);
	});
	syncReplaceConfirm();

	form.addEventListener('submit', function (e) {
		if (config.canTransfer === false) {
			e.preventDefault();
			window.alert(i18n.transferDisabled || 'Export and import are disabled.');
			return;
		}

		var selects = mapBody.querySelectorAll('select');
		if (!selects.length) {
			e.preventDefault();
			window.alert(i18n.selectPackage || 'Select a package file first.');
			return;
		}

		var problems = [];
		var mapped = 0;
		var destCounts = {};

		selects.forEach(function (sel) {
			var val = currentTargetId(sel);
			if (!val || val === '__skip__') {
				return;
			}
			mapped++;
			destCounts[val] = (destCounts[val] || 0) + 1;
			var target = formById(val);
			if (!target) {
				problems.push(
					'[' + val + '] ' + (i18n.unknownForm || 'is not a known form.')
				);
				return;
			}
			if (!target.import_ready) {
				var why = [];
				if (!target.save_submission) {
					why.push(i18n.saveOffShort || 'Save form submissions OFF');
				}
				if (!target.submission_title) {
					why.push(i18n.missingTitleShort || 'missing Form name / save submission title');
				}
				problems.push((target.submission_title || target.form_id) + ' [' + val + ']: ' + why.join('; '));
			}
		});

		if (!mapped) {
			e.preventDefault();
			window.alert(i18n.chooseTarget || 'Choose an import-ready form.');
			return;
		}

		if (problems.length) {
			e.preventDefault();
			window.alert(
				(i18n.importBlocked || 'Import blocked.') + '\n\n' + problems.join('\n')
			);
			return;
		}

		var replaceOn = false;
		modeRadios.forEach(function (radio) {
			if (radio.checked && radio.value === 'replace_form') {
				replaceOn = true;
			}
		});
		if (replaceOn && (!replaceCheck || !replaceCheck.checked)) {
			e.preventDefault();
			window.alert(i18n.replaceConfirm || 'Confirm Replace before importing.');
			return;
		}

		var shared = Object.keys(destCounts).filter(function (id) {
			return destCounts[id] > 1;
		});
		if (replaceOn && shared.length) {
			// Informational only — server handles shared destinations safely.
			window.console && console.info(i18n.sharedDest || 'Shared destination in Replace mode.', shared);
		}
	});
})();

