(function ($) {
	'use strict';

	var models = (window.CPX && CPX.models) || {};
	var modeLabels = (window.CPX && CPX.modes) || {};
	var i18n = (window.CPX && CPX.i18n) || {};

	var extraHelp = {
		sccp: ['Fragmento XML extra', 'XML válido, inserido ao final de <device>. Ex.: <sshUserId>admin</sshUserId>'],
		sip: ['Fragmento XML extra', 'XML válido, inserido ao final de <device>. Ex.: <sshUserId>admin</sshUserId>'],
		mpp: ['Parâmetros extras (flat-profile)', 'Um por linha: Nome_Do_Parametro=valor (ex.: Ring_Tone_1_=2). Têm prioridade sobre os globais.'],
		spa: ['Parâmetros extras (flat-profile)', 'Um por linha: Nome_Do_Parametro=valor. Têm prioridade sobre os globais.']
	};

	/* ---------- formulário do dispositivo ---------- */
	var $model = $('#cpx-model');
	if ($model.length) {
		var $mode = $('#cpx-mode');

		var refresh = function () {
			var m = models[$model.val()];
			var current = $mode.val() || $mode.data('current');
			$mode.empty();
			if (!m) {
				$('#cpx-model-info').text('');
				$('#cpx-mode-help').text('');
				return;
			}
			$.each(m.modes, function (_, k) {
				$mode.append($('<option>').val(k).text(modeLabels[k] || k));
			});
			if ($.inArray(current, m.modes) > -1) {
				$mode.val(current);
			}
			var info = 'Série ' + m.series + ' · até ' + m.lines + ' linha(s)' + (m.wifi ? ' · Wi-Fi' : '');
			if (m.legacy) {
				info += ' · formato legado (validar em campo)';
			}
			$('#cpx-model-info').text(info);
			updateMode();
			updateLineLimit();
		};

		var updateMode = function () {
			var k = $mode.val();
			if (extraHelp[k]) {
				$('#cpx-extra-label').text(extraHelp[k][0]);
				$('#cpx-extra-help').text(extraHelp[k][1]);
			}
			var hints = {
				sccp: 'Arquivo SEP<MAC>.cnf.xml, normalmente via TFTP.',
				sip: 'Arquivo SEP<MAC>.cnf.xml com <sipProfile>.',
				mpp: 'Arquivo <flat-profile>, normalmente via HTTP(S) (Profile_Rule).',
				spa: 'Arquivo <flat-profile> para SPA300/SPA500.'
			};
			$('#cpx-mode-help').text(hints[k] || '');
		};

		var lineCount = function () {
			return $('#cpx-lines tbody tr').length;
		};

		var updateLineLimit = function () {
			var m = models[$model.val()];
			var max = m ? m.lines : 0;
			$('#cpx-line-count').text(max ? '(' + lineCount() + ' de ' + max + ')' : '');
			$('#cpx-add-line').prop('disabled', max && lineCount() >= max);
		};

		var reindex = function ($table, name) {
			$table.find('tbody tr').each(function (i) {
				$(this).find('[name]').each(function () {
					this.name = this.name.replace(new RegExp('\\[' + name + '\\]\\[\\d+\\]'), '[' + name + '][' + i + ']');
				});
			});
		};

		var addRow = function ($table, name) {
			var $body = $table.find('tbody');
			var $last = $body.find('tr').last();
			var $row;
			if ($last.length) {
				$row = $last.clone();
				$row.find('input[type=text],input[type=number],input[type=password]').val('').attr('placeholder', '');
				$row.find('input[type=checkbox]').prop('checked', false);
				$row.find('select').prop('selectedIndex', 0);
			} else {
				$row = $(
					'<tr><td><select name="dev[keys][0][type]"><option value="speed">Discagem rápida</option><option value="blf">BLF</option></select></td>' +
					'<td><input type="text" name="dev[keys][0][label]"></td>' +
					'<td><input type="text" name="dev[keys][0][number]"></td>' +
					'<td><button type="button" class="button-link cpx-rm">✕</button></td></tr>'
				);
			}
			$body.append($row);
			reindex($table, name);
		};

		$('#cpx-add-line').on('click', function () {
			var m = models[$model.val()];
			if (m && lineCount() >= m.lines) {
				window.alert(i18n.maxLines || 'Limite atingido.');
				return;
			}
			addRow($('#cpx-lines'), 'lines');
			updateLineLimit();
		});
		$('#cpx-add-key').on('click', function () {
			addRow($('#cpx-keys'), 'keys');
		});

		$(document).on('click', '.cpx-rm', function () {
			var $table = $(this).closest('table');
			var isLines = $table.attr('id') === 'cpx-lines';
			var $tr = $(this).closest('tr');
			if (isLines && $table.find('tbody tr').length === 1) {
				$tr.find('input[type=text],input[type=number],input[type=password]').val('');
				$tr.find('input[type=checkbox]').prop('checked', false);
			} else {
				$tr.remove();
				reindex($table, isLines ? 'lines' : 'keys');
			}
			updateLineLimit();
		});

		// MAC: normaliza ao sair do campo
		$('#cpx-mac').on('blur', function () {
			var hex = this.value.replace(/[^0-9a-f]/gi, '').toUpperCase();
			if (hex.length === 12) {
				this.value = hex.match(/.{2}/g).join(':');
			}
		});

		// ---- busca de modelo (input + datalist) ----
		var $search = $('#cpx-model-search');
		var $state = $('#cpx-model-state');

		var resolveModel = function (text) {
			var t = $.trim(text).toUpperCase().replace(/^(CISCO|CP)[\s-]*/, '').replace(/^(CISCO|CP)[\s-]*/, '');
			if (!t) { return ''; }
			var keys = Object.keys(models);
			var i;
			for (i = 0; i < keys.length; i++) {
				if (keys[i].toUpperCase() === t) { return keys[i]; }
			}
			var hits = $.grep(keys, function (k) { return k.toUpperCase().indexOf(t) === 0; });
			if (hits.length === 1) { return hits[0]; }
			hits = $.grep(keys, function (k) { return (models[k].label || '').toUpperCase().indexOf(t) > -1; });
			return hits.length === 1 ? hits[0] : '';
		};

		var applySearch = function (fromUser) {
			var key = resolveModel($search.val());
			var changed = key !== $model.val();
			$model.val(key);
			if (key) {
				$state.text('✔ ' + models[key].label).removeClass('cpx-bad').addClass('cpx-ok');
			} else if ($.trim($search.val())) {
				$state.text('✖ modelo não encontrado').removeClass('cpx-ok').addClass('cpx-bad');
			} else {
				$state.text('').removeClass('cpx-ok cpx-bad');
			}
			if (changed) {
				if (fromUser) { $mode.data('current', ''); }
				refresh();
			}
		};

		$search.on('input change', function () { applySearch(true); });
		$search.on('blur', function () {
			var key = $model.val();
			if (key) { $search.val(key); }
		});
		$('#cpx-form').on('submit', function (e) {
			if (!$model.val()) {
				e.preventDefault();
				$search.trigger('focus');
				window.alert('Escolha um modelo válido da lista (digite para buscar).');
			}
		});

		$mode.on('change', updateMode);
		applySearch(false);
		refresh();
	}

	/* ---------- lista ---------- */
	$('#cpx-all').on('change', function () {
		$('input[name="ids[]"]').prop('checked', this.checked);
	});
	$('.cpx-del').on('click', function (e) {
		if (!window.confirm(i18n.confirm || 'Confirma?')) {
			e.preventDefault();
		}
	});
	$('[data-cpx-bulk]').on('click', function (e) {
		var $f = $(this).closest('form');
		var act = $f.find('[name=bulk_action]').val();
		if (act === 'delete' && !window.confirm(i18n.confirm || 'Confirma?')) {
			e.preventDefault();
		}
	});


	/* ---------- lista de modelos: filtro ---------- */
	$('#cpx-model-filter').on('input', function () {
		var q = $.trim(this.value).toLowerCase();
		$('#cpx-models-table tbody tr').each(function () {
			$(this).toggle(!q || $(this).text().toLowerCase().indexOf(q) > -1);
		});
	});

	/* ---------- dialplan ---------- */
	var $dp = $('#cpx-dp-rules');
	if ($dp.length) {
		var dpReindex = function () {
			$dp.find('tbody tr').each(function (i) {
				$(this).find('[name]').each(function () {
					this.name = this.name.replace(/\[rules\]\[\d+\]/, '[rules][' + i + ']');
				});
			});
			$('#cpx-dp-count').text('(' + $dp.find('tbody tr').length + ')');
		};

		$('#cpx-dp-add').on('click', function () {
			var $last = $dp.find('tbody tr').last();
			var $row = $last.clone();
			$row.find('input[type=text],input[type=number]').val('');
			$row.find('input[type=checkbox]').prop('checked', true);
			$row.find('select').prop('selectedIndex', 0);
			$dp.find('tbody').append($row);
			dpReindex();
			$row.find('input[type=text]').first().trigger('focus');
		});
		$dp.on('click', '.cpx-rm', function () {
			var $tr = $(this).closest('tr');
			if ($dp.find('tbody tr').length === 1) {
				$tr.find('input[type=text],input[type=number]').val('');
			} else {
				$tr.remove();
			}
			dpReindex();
		});
		$dp.on('click', '.cpx-up', function () {
			var $tr = $(this).closest('tr');
			$tr.prev().before($tr);
			dpReindex();
		});
		$dp.on('click', '.cpx-down', function () {
			var $tr = $(this).closest('tr');
			$tr.next().after($tr);
			dpReindex();
		});
		dpReindex();

		// Mesma conversão padrão -> regex que o PHP (CPX_Dialplan::to_regex)
		var esc = function (c) { return c.replace(/[.*+?^${}()|[\]\\\/#-]/g, '\\$&'); };
		var toRegex = function (p) {
			var re = '', last = null, i, c, j, atom, set;
			for (i = 0; i < p.length; i++) {
				c = p.charAt(i);
				if (c === '[') {
					j = p.indexOf(']', i);
					if (j < 0) { return null; }
					set = p.substring(i + 1, j).replace(/x/gi, '0-9').replace(/[^0-9*#+\-]/g, '');
					atom = '[' + set + ']';
					i = j;
				} else if (c === 'x' || c === 'X') {
					atom = '[0-9]';
				} else if (c === '.') {
					re += (last === null) ? '[0-9*#+]*' : '*';
					last = null;
					continue;
				} else {
					atom = esc(c);
				}
				re += atom;
				last = atom;
			}
			try { return new RegExp('^' + re + '$'); } catch (e) { return null; }
		};

		var runTest = function () {
			var num = $('#cpx-dp-number').val().replace(/[^0-9*#+]/g, '');
			var $out = $('#cpx-dp-result').removeClass('cpx-ok cpx-bad');
			if (!num) { $out.text('Digite um número para testar.'); return; }
			var hit = null, idx = 0, rows = $dp.find('tbody tr'), k;
			for (k = 0; k < rows.length; k++) {
				var $r = $(rows[k]);
				if (!$r.find('input[type=checkbox]').prop('checked')) { continue; }
				var m = $.trim($r.find('input[name$="[match]"]').val());
				var re = m ? toRegex(m) : null;
				if (re && re.test(num)) {
					hit = { m: m, t: $r.find('input[name$="[timeout]"]').val(), rw: $r.find('input[name$="[rewrite]"]').val() };
					idx = k + 1;
					break;
				}
			}
			if (hit) {
				var t = hit.t === '' ? ($('#dp_timeout').val() + ' s (padrão)') : (hit.t + ' s');
				$out.addClass('cpx-ok').text('✔ "' + num + '" casa com a regra ' + idx + ' (' + hit.m + '). Timeout: ' + t +
					(hit.rw ? '. Será discado: ' + hit.rw + num : '') + '.');
			} else {
				$out.addClass('cpx-bad').text('✖ "' + num + '" não casa com nenhuma regra ativa: o telefone esperaria o botão Discar (ou rejeitaria, conforme o firmware).');
			}
		};
		$('#cpx-dp-test').on('click', runTest);
		$('#cpx-dp-number').on('keydown', function (e) {
			if (e.which === 13) { e.preventDefault(); runTest(); }
		});
	}

	/* ---------- copiar ---------- */
	$(document).on('click', '[data-cpx-copy]', function () {
		var $btn = $(this);
		var text = $($btn.data('cpx-copy')).text();
		var done = function () {
			var old = $btn.text();
			$btn.text(i18n.copied || 'Copiado!');
			setTimeout(function () { $btn.text(old); }, 1200);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
		} else {
			var $t = $('<textarea>').val(text).appendTo('body').select();
			document.execCommand('copy');
			$t.remove();
			done();
		}
	});
})(jQuery);
