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

/**
 * EventFlow Pro v1.1.0 (EventON 5.1.3 parity) — Admin Enhancements
 * Custom Meta repeater, Settings Search, AI Translator tools, and Location Map Picker.
 */
(function () {
	'use strict';

	const cfg = window.efpAdmin || { ajaxUrl: '', nonce: '' };

	// 1. Custom Meta Fields Repeater
	const addCmBtn = document.getElementById('efp-add-custom-meta');
	const cmContainer = document.getElementById('efp-custom-meta-repeater');
	if (addCmBtn && cmContainer) {
		addCmBtn.addEventListener('click', () => {
			const idx = cmContainer.querySelectorAll('.efp-custom-meta-row').length;
			const row = document.createElement('div');
			row.className = 'efp-repeater-row efp-custom-meta-row';
			row.style.gridTemplateColumns = '1fr 110px 1.4fr 140px auto';
			row.innerHTML =
				'<input type="text" name="efp_custom_meta[' + idx + '][label]" placeholder="Etiqueta (ej. Brochure PDF)" />' +
				'<select name="efp_custom_meta[' + idx + '][type]"><option value="text">Texto</option><option value="link">Enlace</option><option value="file">Archivo / PDF</option></select>' +
				'<input type="text" name="efp_custom_meta[' + idx + '][value]" placeholder="Valor o URL del archivo..." />' +
				'<select name="efp_custom_meta[' + idx + '][visibility]"><option value="always">Siempre visible</option><option value="before_event">Antes del evento</option><option value="during_event">Durante el evento</option><option value="after_event">Después del evento</option><option value="logged_in">Solo registrados</option></select>' +
				'<button type="button" class="button efp-remove-row">&times;</button>';
			cmContainer.appendChild(row);
		});
		cmContainer.addEventListener('click', (e) => {
			if (e.target.classList.contains('efp-remove-row')) {
				const row = e.target.closest('.efp-custom-meta-row');
				if (row && cmContainer.querySelectorAll('.efp-custom-meta-row').length > 1) row.remove();
			}
		});
	}

	// 2. Settings Instant Search & Highlight (EventON 5.0)
	const settingsSearch = document.getElementById('efp-settings-search');
	const settingsForm = document.getElementById('efp-settings-form');
	if (settingsSearch && settingsForm) {
		settingsSearch.addEventListener('input', () => {
			const q = settingsSearch.value.trim().toLowerCase();
			settingsForm.querySelectorAll('.efp-field').forEach((field) => {
				const txt = (field.textContent || '').toLowerCase();
				const match = !q || txt.includes(q);
				field.style.display = match ? '' : 'none';
				field.style.outline = q && match ? '2px solid #2563eb' : '';
				field.style.borderRadius = q && match ? '8px' : '';
				field.style.padding = q && match ? '6px' : '';
			});
		});
	}

	// 3. Translator AI 1-Click, Clear All & Next String (EventON 5.1)
	const aiTransBtn = document.getElementById('efp-btn-ai-translate');
	const aiTransStatus = document.getElementById('efp-ai-translate-status');
	if (aiTransBtn) {
		aiTransBtn.addEventListener('click', async () => {
			const targetLang = (document.getElementById('efp-ai-target-lang')?.value || '').trim();
			if (!targetLang) {
				alert('Escribe el idioma destino (ej. English, Português, Français).');
				return;
			}
			aiTransBtn.disabled = true;
			if (aiTransStatus) aiTransStatus.textContent = 'Traduciendo con IA...';

			const body = new URLSearchParams({
				action: 'efp_ai_translate_slot',
				nonce: cfg.nonce,
				slot: aiTransBtn.dataset.slot || 'L2',
				target_lang: targetLang,
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body });
				const json = await res.json();
				if (json.success && json.data && json.data.strings) {
					Object.entries(json.data.strings).forEach(([k, v]) => {
						const inp = document.getElementById('efp_tr_' + k);
						if (inp) inp.value = v;
					});
					if (aiTransStatus) aiTransStatus.textContent = json.data.message || 'Traducido.';
				} else if (aiTransStatus) {
					aiTransStatus.textContent = (json.data && json.data.message) || 'Error al traducir.';
				}
			} catch (err) {
				if (aiTransStatus) aiTransStatus.textContent = 'Error de conexión.';
			} finally {
				aiTransBtn.disabled = false;
			}
		});
	}

	const clearStringsBtn = document.getElementById('efp-btn-clear-strings');
	if (clearStringsBtn) {
		clearStringsBtn.addEventListener('click', () => {
			if (!window.confirm('¿Limpiar todas las cadenas de traducción de este idioma?')) return;
			document.querySelectorAll('.efp-tr-input').forEach((inp) => {
				inp.value = '';
			});
		});
	}

	const nextStringBtn = document.getElementById('efp-btn-next-string');
	if (nextStringBtn) {
		let trIdx = 0;
		nextStringBtn.addEventListener('click', () => {
			const inputs = Array.from(document.querySelectorAll('.efp-tr-input'));
			if (!inputs.length) return;
			trIdx = (trIdx + 1) % inputs.length;
			inputs[trIdx].focus();
			inputs[trIdx].scrollIntoView({ behavior: 'smooth', block: 'center' });
		});
	}

	// 4. Reusable Interactive Leaflet Map Picker (Taxonomy & Event Editor)
	const activeAdminMaps = [];

	function initLeafletPicker(opts) {
		const pickerEl = document.getElementById(opts.mapId);
		if (!pickerEl || typeof window.L === 'undefined') return;

		const latInput = document.getElementById(opts.latId);
		const lngInput = document.getElementById(opts.lngId);
		const addrInput = opts.addrId ? document.getElementById(opts.addrId) : null;
		const searchInput = opts.searchId ? document.getElementById(opts.searchId) : null;
		const searchBtn = opts.searchBtnId ? document.getElementById(opts.searchBtnId) : null;
		const initLat = parseFloat(pickerEl.dataset.lat || '-12.046374');
		const initLng = parseFloat(pickerEl.dataset.lng || '-77.042793');

		const map = window.L.map(pickerEl).setView([initLat, initLng], 14);
		window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
			attribution: '&copy; OpenStreetMap contributors',
		}).addTo(map);
		activeAdminMaps.push(map);

		const marker = window.L.marker([initLat, initLng], { draggable: true }).addTo(map);

		function updateCoords(lat, lng) {
			if (latInput) latInput.value = Number(lat).toFixed(6);
			if (lngInput) lngInput.value = Number(lng).toFixed(6);
		}

		map.on('click', (e) => {
			marker.setLatLng(e.latlng);
			updateCoords(e.latlng.lat, e.latlng.lng);
		});

		marker.on('dragend', () => {
			const pos = marker.getLatLng();
			updateCoords(pos.lat, pos.lng);
		});

		[latInput, lngInput].forEach((inp) => {
			if (!inp) return;
			inp.addEventListener('change', () => {
				const lat = parseFloat(latInput ? latInput.value : '');
				const lng = parseFloat(lngInput ? lngInput.value : '');
				if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
					marker.setLatLng([lat, lng]);
					map.setView([lat, lng], map.getZoom());
				}
			});
		});

		async function searchLocationOnMap() {
			const query = (searchInput ? searchInput.value : '').trim();
			if (!query) return;
			if (searchBtn) searchBtn.disabled = true;
			try {
				const url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(query);
				const res = await fetch(url, { headers: { Accept: 'application/json' } });
				const rows = await res.json();
				if (Array.isArray(rows) && rows.length > 0) {
					const lat = parseFloat(rows[0].lat);
					const lng = parseFloat(rows[0].lon);
					if (!Number.isNaN(lat) && !Number.isNaN(lng)) {
						marker.setLatLng([lat, lng]);
						map.setView([lat, lng], 16);
						updateCoords(lat, lng);
						if (addrInput && !addrInput.value.trim() && rows[0].display_name) {
							addrInput.value = rows[0].display_name;
						}
					}
				} else {
					alert('No se encontró esa dirección en OpenStreetMap. Intenta con otra referencia o haz clic en el mapa.');
				}
			} catch (err) {
				alert('No se pudo consultar OpenStreetMap en este momento.');
			} finally {
				if (searchBtn) searchBtn.disabled = false;
			}
		}

		if (searchBtn) {
			searchBtn.addEventListener('click', searchLocationOnMap);
		}
		if (searchInput) {
			searchInput.addEventListener('keydown', (e) => {
				if (e.key === 'Enter') {
					e.preventDefault();
					searchLocationOnMap();
				}
			});
		}

		setTimeout(() => map.invalidateSize(), 250);
	}

	initLeafletPicker({
		mapId: 'efp-loc-map-picker',
		latId: 'efp_loc_lat',
		lngId: 'efp_loc_lng',
		addrId: 'efp_loc_address',
		searchId: 'efp-loc-map-search',
		searchBtnId: 'efp-loc-map-search-btn',
	});

	initLeafletPicker({
		mapId: 'efp-event-map-picker',
		latId: 'efp_event_lat',
		lngId: 'efp_event_lng',
		addrId: 'efp_location_address',
		searchId: 'efp-event-map-search',
		searchBtnId: 'efp-event-map-search-btn',
	});

	// Refresh Leaflet tiles whenever switching metabox tabs (e.g. opening Ubicación (Mapa))
	document.querySelectorAll('.efp-tab-btn').forEach((btn) => {
		btn.addEventListener('click', () => {
			setTimeout(() => {
				activeAdminMaps.forEach((m) => m.invalidateSize());
			}, 120);
		});
	});

	// 4B. EventON-style Event Color Side MetaBox Swatches & Light/Dark Preview
	const eventColorInput = document.getElementById('efp_color');
	const colorSchemeSel = document.getElementById('efp_color_scheme');
	const colorPreviewBar = document.getElementById('efp-color-preview-bar');
	const colorHexLabel = document.getElementById('efp-color-hex-label');
	if (eventColorInput) {
		function isDarkHex(hex) {
			const h = String(hex || '').replace('#', '');
			if (h.length !== 6) return true;
			const r = parseInt(h.slice(0, 2), 16);
			const g = parseInt(h.slice(2, 4), 16);
			const b = parseInt(h.slice(4, 6), 16);
			return (r * 299 + g * 587 + b * 114) / 1000 < 145;
		}
		function syncEventColorUI(hex) {
			const clean = String(hex || '#2563eb').toLowerCase();
			eventColorInput.value = clean;
			const scheme = colorSchemeSel ? colorSchemeSel.value : 'auto';
			const dark = scheme === 'dark' ? true : scheme === 'light' ? false : isDarkHex(clean);
			if (colorPreviewBar) {
				colorPreviewBar.style.background = clean;
				colorPreviewBar.style.color = dark ? '#ffffff' : '#0f172a';
			}
			if (colorHexLabel) colorHexLabel.textContent = clean.toUpperCase();
			document.querySelectorAll('[data-efp-swatch]').forEach((sw) => {
				const selected = (sw.dataset.efpSwatch || '').toLowerCase() === clean;
				sw.classList.toggle('is-selected', selected);
				sw.style.borderColor = selected ? '#0f172a' : 'rgba(15,23,42,0.12)';
			});
		}
		eventColorInput.addEventListener('input', () => syncEventColorUI(eventColorInput.value));
		if (colorSchemeSel) {
			colorSchemeSel.addEventListener('change', () => syncEventColorUI(eventColorInput.value));
		}
		document.querySelectorAll('[data-efp-swatch]').forEach((sw) => {
			sw.addEventListener('click', () => syncEventColorUI(sw.dataset.efpSwatch));
		});
		syncEventColorUI(eventColorInput.value);
	}

	// 5. WordPress Media Library Picker for Taxonomy & Event Logos
	function openMediaFrame(onSelect) {
		if (!window.wp || !window.wp.media) {
			alert('La librería de medios de WordPress no está disponible en esta pantalla.');
			return;
		}
		const frame = window.wp.media({
			title: 'Seleccionar logo',
			button: { text: 'Usar este logo' },
			library: { type: 'image' },
			multiple: false,
		});
		frame.on('select', () => {
			const attachment = frame.state().get('selection').first();
			if (attachment) {
				const json = attachment.toJSON();
				if (json && json.url) onSelect(json.url);
			}
		});
		frame.open();
	}

	document.addEventListener('click', (e) => {
		const taxBtn = e.target.closest('.efp-media-upload-btn');
		if (taxBtn) {
			e.preventDefault();
			const targetSel = taxBtn.dataset.target;
			const previewSel = taxBtn.dataset.preview;
			openMediaFrame((url) => {
				const inp = targetSel ? document.querySelector(targetSel) : null;
				if (inp) inp.value = url;
				const preview = previewSel ? document.querySelector(previewSel) : null;
				if (preview) {
					preview.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="" style="max-height:64px;max-width:160px;object-fit:contain;border:1px solid #d1d5db;border-radius:6px;padding:4px;background:#fff;" />';
				}
			});
			return;
		}

		const rowBtn = e.target.closest('.efp-row-media-btn');
		if (rowBtn) {
			e.preventDefault();
			const row = rowBtn.closest('.efp-logo-row, .efp-repeater-row');
			if (!row) return;
			openMediaFrame((url) => {
				const inp = row.querySelector('.efp-logo-url-input');
				if (inp) inp.value = url;
				let thumb = row.querySelector('.efp-logo-mini-preview');
				if (!thumb) {
					thumb = document.createElement('img');
					thumb.className = 'efp-logo-mini-preview';
					thumb.style.cssText = 'height:34px;width:58px;object-fit:contain;border:1px solid #d1d5db;border-radius:4px;background:#fff;padding:2px;';
					row.insertBefore(thumb, rowBtn);
				}
				thumb.src = url;
			});
		}
	});

	// 6. Unlimited Organizers & Sponsors Logo Repeaters in Event MetaBox
	function setupLogoRepeater(addBtnId, containerId, fieldName, namePlaceholder) {
		const addBtn = document.getElementById(addBtnId);
		const container = document.getElementById(containerId);
		if (!addBtn || !container) return;

		let nextIdx = container.querySelectorAll('.efp-logo-row').length + 1;

		addBtn.addEventListener('click', () => {
			const idx = nextIdx++;
			const row = document.createElement('div');
			row.className = 'efp-repeater-row efp-logo-row';
			row.style.cssText = 'grid-template-columns:1fr 1.2fr auto auto 1fr auto;align-items:center;';
			row.innerHTML =
				'<input type="text" name="' + fieldName + '[' + idx + '][name]" placeholder="' + namePlaceholder + '" />' +
				'<input type="url" class="efp-logo-url-input" name="' + fieldName + '[' + idx + '][logo]" placeholder="URL del logo..." />' +
				'<button type="button" class="button efp-row-media-btn">Subir logo</button>' +
				'<input type="url" name="' + fieldName + '[' + idx + '][url]" placeholder="Sitio web (opcional)" />' +
				'<button type="button" class="button efp-remove-row">&times;</button>';
			container.appendChild(row);
		});

		container.addEventListener('click', (e) => {
			if (e.target.classList.contains('efp-remove-row')) {
				const row = e.target.closest('.efp-logo-row');
				if (row && container.querySelectorAll('.efp-logo-row').length > 1) {
					row.remove();
				}
			}
		});
	}

	setupLogoRepeater('efp-add-org-logo', 'efp-org-logos-repeater', 'efp_org_logos', 'Nombre del organizador');
	setupLogoRepeater('efp-add-sponsor-logo', 'efp-sponsor-logos-repeater', 'efp_sponsor_logos', 'Nombre del auspiciador / sponsor');
})();
