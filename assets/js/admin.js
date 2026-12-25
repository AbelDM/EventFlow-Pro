/**
 * EventFlow Pro — Admin Interactions (Vanilla JS, Zero External Dependencies)
 */
(function () {
	'use strict';

	const cfg = window.efpAdmin || { ajaxUrl: '', nonce: '', i18n: {} };

	// 1. MetaBox Tabs
	document.querySelectorAll('[data-efp-tabs]').forEach((wrap) => {
		const buttons = wrap.querySelectorAll('.efp-tab-btn');
		const panels = wrap.querySelectorAll('.efp-tab-panel');
		buttons.forEach((btn) => {
			btn.addEventListener('click', () => {
				const target = btn.dataset.tab;
				buttons.forEach((b) => b.classList.toggle('is-active', b === btn));
				panels.forEach((p) => p.classList.toggle('is-active', p.dataset.panel === target));
			});
		});
	});

	// 2. FAQs Repeater
	const addFaqBtn = document.getElementById('efp-add-faq');
	const faqsContainer = document.getElementById('efp-faqs-repeater');
	if (addFaqBtn && faqsContainer) {
		addFaqBtn.addEventListener('click', () => {
			const idx = faqsContainer.querySelectorAll('.efp-repeater-row').length;
			const row = document.createElement('div');
			row.className = 'efp-repeater-row';
			row.innerHTML =
				'<input type="text" name="efp_faqs[' + idx + '][q]" placeholder="Pregunta frecuente..." />' +
				'<textarea name="efp_faqs[' + idx + '][a]" rows="2" placeholder="Respuesta..."></textarea>' +
				'<button type="button" class="button efp-remove-row">&times;</button>';
			faqsContainer.appendChild(row);
		});
		faqsContainer.addEventListener('click', (e) => {
			if (e.target.classList.contains('efp-remove-row')) {
				const row = e.target.closest('.efp-repeater-row');
				if (row && faqsContainer.querySelectorAll('.efp-repeater-row').length > 1) {
					row.remove();
				}
			}
		});
	}

	// 3. Modules Panel: Filter, Search & AJAX Toggle
	const filterWrap = document.querySelector('[data-efp-module-filters]');
	const searchInput = document.getElementById('efp-module-search');
	const moduleCards = document.querySelectorAll('.efp-module-card');
	let activeCategory = 'all';

	function applyModuleFilters() {
		const term = (searchInput ? searchInput.value : '').trim().toLowerCase();
		moduleCards.forEach((card) => {
			const catMatch = activeCategory === 'all' || card.dataset.category === activeCategory;
			const textMatch = !term || (card.dataset.search || '').includes(term);
			card.classList.toggle('is-hidden', !(catMatch && textMatch));
		});
	}

	if (filterWrap) {
		filterWrap.addEventListener('click', (e) => {
			const pill = e.target.closest('.efp-pill');
			if (!pill) return;
			activeCategory = pill.dataset.cat || 'all';
			filterWrap.querySelectorAll('.efp-pill').forEach((p) => p.classList.toggle('is-active', p === pill));
			applyModuleFilters();
		});
	}
	if (searchInput) {
		searchInput.addEventListener('input', applyModuleFilters);
	}

	document.querySelectorAll('.efp-module-toggle').forEach((checkbox) => {
		checkbox.addEventListener('change', async () => {
			const card = checkbox.closest('.efp-module-card');
			const body = new URLSearchParams({
				action: 'efp_toggle_module',
				nonce: cfg.nonce,
				module_id: checkbox.dataset.moduleId || '',
				enabled: checkbox.checked ? '1' : '0',
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body });
				const data = await res.json();
				if (!data.success) {
					checkbox.checked = !checkbox.checked;
					alert((data.data && data.data.message) || cfg.i18n.error);
				} else if (card) {
					card.classList.toggle('is-enabled', checkbox.checked);
				}
			} catch (err) {
				checkbox.checked = !checkbox.checked;
				alert(cfg.i18n.error);
			}
		});
	});

	// 4. EventTop & EventCard Drag & Drop Designer
	document.querySelectorAll('.efp-sortable-list').forEach((list) => {
		let dragged = null;

		list.addEventListener('dragstart', (e) => {
			const item = e.target.closest('.efp-sortable-item');
			if (!item) return;
			dragged = item;
			item.classList.add('is-dragging');
		});

		list.addEventListener('dragend', () => {
			if (dragged) {
				dragged.classList.remove('is-dragging');
				dragged = null;
			}
		});

		list.addEventListener('dragover', (e) => {
			e.preventDefault();
			const target = e.target.closest('.efp-sortable-item');
			if (!dragged || !target || target === dragged) return;
			const rect = target.getBoundingClientRect();
			const after = e.clientY > rect.top + rect.height / 2;
			list.insertBefore(dragged, after ? target.nextSibling : target);
		});
	});

	const saveDesignerBtn = document.getElementById('efp-save-designer');
	const designerStatus = document.getElementById('efp-designer-status');
	if (saveDesignerBtn) {
		saveDesignerBtn.addEventListener('click', async () => {
			const payload = { eventtop: [], eventcard: [] };
			document.querySelectorAll('.efp-sortable-list').forEach((list) => {
				const zone = list.dataset.zone;
				if (!zone || !payload[zone]) return;
				list.querySelectorAll('.efp-sortable-item').forEach((item) => {
					const cb = item.querySelector('input[type="checkbox"]');
					payload[zone].push({
						id: item.dataset.id,
						label: item.dataset.label,
						enabled: !!(cb && cb.checked),
					});
				});
			});

			if (designerStatus) designerStatus.textContent = cfg.i18n.saving || 'Guardando...';
			const body = new URLSearchParams({
				action: 'efp_save_designer',
				nonce: cfg.nonce,
				layout: JSON.stringify(payload),
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body });
				const data = await res.json();
				if (designerStatus) {
					designerStatus.textContent = (data.data && data.data.message) || cfg.i18n.saved;
				}
			} catch (err) {
				if (designerStatus) designerStatus.textContent = cfg.i18n.error;
			}
		});
	}

	// 5. GitHub Updater AJAX Manual Check
	const checkUpdatesBtn = document.getElementById('efp-btn-check-updates');
	const updateStatusMsg = document.getElementById('efp-update-status-msg');
	const remoteVerEl = document.getElementById('efp-remote-version');
	const lastCheckedEl = document.getElementById('efp-last-checked');
	const changelogBox = document.getElementById('efp-changelog-box');
	const changelogContent = document.getElementById('efp-changelog-content');

	if (checkUpdatesBtn) {
		checkUpdatesBtn.addEventListener('click', async () => {
			checkUpdatesBtn.disabled = true;
			if (updateStatusMsg) updateStatusMsg.textContent = cfg.i18n.checking || 'Consultando GitHub...';

			const body = new URLSearchParams({
				action: 'efp_check_updates',
				nonce: cfg.nonce,
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body });
				const json = await res.json();
				const d = json.data || {};
				if (updateStatusMsg) updateStatusMsg.textContent = d.message || cfg.i18n.error;
				if (d.remote_version && remoteVerEl) remoteVerEl.textContent = 'v' + d.remote_version;
				if (d.checked_at && lastCheckedEl) lastCheckedEl.textContent = d.checked_at;
				if (d.changelog && changelogBox && changelogContent) {
					changelogContent.innerHTML = d.changelog;
					changelogBox.style.display = 'block';
				}
			} catch (err) {
				if (updateStatusMsg) updateStatusMsg.textContent = cfg.i18n.error;
			} finally {
				checkUpdatesBtn.disabled = false;
			}
		});
	}

	// 6. Interactive Shortcode Builder
	const scBuilder = document.getElementById('efp-shortcode-builder');
	const scOutput = document.getElementById('efp-shortcode-output');
	const scCopyBtn = document.getElementById('efp-copy-shortcode');

	if (scBuilder && scOutput) {
		function rebuildShortcode() {
			const parts = ['[eventflow_calendar'];
			scBuilder.querySelectorAll('[data-sc-param]').forEach((el) => {
				const key = el.dataset.scParam;
				if (el.type === 'checkbox') {
					if (el.checked) parts.push(key + '="' + el.value + '"');
				} else if (el.value && el.value.trim() !== '') {
					parts.push(key + '="' + el.value.trim() + '"');
				}
			});
			scOutput.textContent = parts.join(' ') + ']';
		}

		scBuilder.addEventListener('change', rebuildShortcode);
		scBuilder.addEventListener('input', rebuildShortcode);
		rebuildShortcode();

		if (scCopyBtn) {
			scCopyBtn.addEventListener('click', async () => {
				try {
					await navigator.clipboard.writeText(scOutput.textContent);
					const orig = scCopyBtn.textContent;
					scCopyBtn.textContent = cfg.i18n.copied || 'Copiado';
					setTimeout(() => {
						scCopyBtn.textContent = orig;
					}, 1800);
				} catch (err) {
					// Fallback
					window.prompt('Copia el shortcode:', scOutput.textContent);
				}
			});
		}
	}
})();
