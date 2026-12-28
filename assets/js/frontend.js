/**
 * EventFlow Pro — Frontend Interactive Engine
 * Handles Accordion, Modal/Lightbox, Local Timezone (Intl.DateTimeFormat),
 * Month Jumper, AJAX Filters Plus, View Switching, Load More, Slider & Leaflet Maps.
 */
(function () {
	'use strict';

	const cfg = window.efpFront || { ajaxUrl: '', nonce: '', mapProvider: 'osm' };

	function initMaps(scope) {
		if (typeof window.L === 'undefined') return;

		// Full Events Map View with numeric cluster markers
		scope.querySelectorAll('[data-efp-map]').forEach((el) => {
			if (el.dataset.mapInit === '1') return;
			el.dataset.mapInit = '1';

			let markers = [];
			try {
				markers = JSON.parse(el.dataset.markers || '[]');
			} catch (e) {
				markers = [];
			}
			if (!markers.length) return;

			const map = window.L.map(el).setView([markers[0].lat, markers[0].lng], 12);
			window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				attribution: '&copy; OpenStreetMap contributors',
			}).addTo(map);

			const bounds = [];
			markers.forEach((group) => {
				const count = (group.events || []).length;
				const icon = window.L.divIcon({
					className: 'efp-map-cluster-wrapper',
					html: '<div class="efp-map-cluster-pin">' + count + '</div>',
					iconSize: [34, 34],
					iconAnchor: [17, 17],
				});

				const listHtml = (group.events || [])
					.map((ev) => '<li><a href="' + ev.url + '"><strong>' + ev.title + '</strong></a><br><small>' + ev.date + '</small></li>')
					.join('');

				const popupHtml =
					'<div class="efp-map-popup"><strong>' +
					group.location +
					'</strong>' +
					(group.address ? '<p style="margin:2px 0 6px;font-size:12px;">' + group.address + '</p>' : '') +
					'<ul style="margin:0;padding-left:16px;">' +
					listHtml +
					'</ul></div>';

				window.L.marker([group.lat, group.lng], { icon }).addTo(map).bindPopup(popupHtml);
				bounds.push([group.lat, group.lng]);
			});

			if (bounds.length > 1) {
				map.fitBounds(bounds, { padding: [32, 32] });
			}
		});

		// Mini Location Maps inside EventCard
		scope.querySelectorAll('.efp-mini-map').forEach((el) => {
			if (el.dataset.mapInit === '1' || el.offsetParent === null) return;
			const lat = parseFloat(el.dataset.lat || '');
			const lng = parseFloat(el.dataset.lng || '');
			if (Number.isNaN(lat) || Number.isNaN(lng)) return;

			el.dataset.mapInit = '1';
			const map = window.L.map(el).setView([lat, lng], 15);
			window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				attribution: '&copy; OpenStreetMap',
			}).addTo(map);
			window.L.marker([lat, lng]).addTo(map).bindPopup(el.dataset.title || '');
			setTimeout(() => map.invalidateSize(), 180);
		});
	}

	function handleLocalTimezoneButton(btn) {
		const startIso = btn.dataset.startIso;
		const endIso = btn.dataset.endIso;
		const label = btn.dataset.label || 'Tu hora local:';
		const output = btn.parentElement && btn.parentElement.querySelector('.efp-local-tz-output');
		if (!startIso || !output) return;

		try {
			const userTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
			const dateFmt = new Intl.DateTimeFormat('es-PE', {
				day: '2-digit',
				month: '2-digit',
				year: 'numeric',
				timeZone: userTz,
			});
			const timeFmt = new Intl.DateTimeFormat('es-PE', {
				hour: '2-digit',
				minute: '2-digit',
				hour12: true,
				timeZone: userTz,
			});
			const sDateObj = new Date(startIso);
			const sDate = dateFmt.format(sDateObj);
			const sTime = timeFmt.format(sDateObj);
			let rangeText = sDate + ' · ' + sTime;
			if (endIso) {
				const eDateObj = new Date(endIso);
				const eDate = dateFmt.format(eDateObj);
				const eTime = timeFmt.format(eDateObj);
				if (eDate === sDate) {
					rangeText = sDate + ' · ' + sTime + ' – ' + eTime;
				} else {
					rangeText = sDate + ' ' + sTime + ' → ' + eDate + ' ' + eTime;
				}
			}
			output.textContent = label + ' ' + rangeText + ' (' + userTz + ')';
			output.hidden = false;
		} catch (e) {
			output.textContent = startIso;
			output.hidden = false;
		}
	}

	document.querySelectorAll('[data-efp-calendar]').forEach((cal) => {
		let state = {};
		try {
			state = JSON.parse(cal.dataset.config || '{}');
		} catch (e) {
			state = { view: 'list', lang: 'L1', month: new Date().getMonth() + 1, year: new Date().getFullYear(), limit: 10 };
		}
		state.page = 1;
		state.search = '';
		state.price_filter = '';
		state.time_scope = state.time_scope || 'all';
		state.happening_now = state.happening_now || 'no';
		state.past_only = state.past_only || 'no';

		const bodyEl = cal.querySelector('[data-efp-body]');
		const footerEl = cal.querySelector('[data-efp-footer]');
		const loadMoreBtn = cal.querySelector('[data-efp-load-more]');
		const monthSel = cal.querySelector('.efp-jumper-month');
		const yearSel = cal.querySelector('.efp-jumper-year');
		const jumperWrap = cal.querySelector('.efp-month-jumper');
		const pastBtn = cal.querySelector('[data-efp-toggle-past]');
		const modal = cal.querySelector('[data-efp-modal]');
		const modalContent = cal.querySelector('[data-efp-modal-content]');

		if (jumperWrap && state.past_only === 'yes') {
			jumperWrap.classList.add('is-past-mode');
		}

		async function fetchCalendar(append = false) {
			if (!bodyEl) return;
			if (!append) {
				bodyEl.style.opacity = '0.55';
				state.page = 1;
			}

			const payload = new URLSearchParams({
				action: 'efp_load_calendar',
				nonce: cfg.nonce,
				view: state.view || 'list',
				lang: state.lang || 'L1',
				month: String(state.month || 0),
				year: String(state.year || 0),
				limit: String(state.limit || 10),
				page: String(state.page || 1),
				category: state.category || '',
				location: state.location || '',
				organizer: state.organizer || '',
				search: state.search || '',
				price_filter: state.price_filter || '',
				time_scope: state.time_scope || 'all',
				orderby: state.orderby || 'start_ts',
				order: state.order || 'ASC',
				exclude_ids: state.exclude_ids || '',
				featured_only: state.featured_only || 'no',
				hide_past: state.hide_past || 'no',
				happening_now: state.happening_now || 'no',
				past_only: state.past_only || 'no',
				interaction: state.interaction || '',
				append: append ? '1' : '0',
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: payload });
				const json = await res.json();
				if (json.success && json.data) {
					if (append) {
						const list = bodyEl.querySelector('.efp-events-list');
						if (list) list.insertAdjacentHTML('beforeend', json.data.html);
					} else {
						bodyEl.innerHTML = json.data.html;
					}
					if (footerEl) footerEl.hidden = !json.data.has_more;
					if (loadMoreBtn) loadMoreBtn.dataset.page = String(json.data.page || 1);
					initMaps(bodyEl);
				}
			} finally {
				bodyEl.style.opacity = '1';
			}
		}

		async function openModal(eventId, lang) {
			if (!modal || !modalContent) return;
			modalContent.innerHTML = '<div style="padding:32px;text-align:center;">Cargando...</div>';
			modal.hidden = false;

			const payload = new URLSearchParams({
				action: 'efp_get_event_modal',
				nonce: cfg.nonce,
				event_id: String(eventId),
				lang: lang || state.lang || 'L1',
			});

			try {
				const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: payload });
				const json = await res.json();
				if (json.success && json.data) {
					modalContent.innerHTML = json.data.html;
					setTimeout(() => initMaps(modalContent), 80);
				}
			} catch (e) {
				modalContent.innerHTML = '<div style="padding:24px;">Error al cargar el evento.</div>';
			}
		}

		function syncJumpers() {
			if (monthSel) monthSel.value = String(state.month);
			if (yearSel) yearSel.value = String(state.year);
		}

		function clearPastMode() {
			if (state.past_only === 'yes') {
				state.past_only = 'no';
				if (pastBtn) {
					pastBtn.classList.remove('is-active');
					pastBtn.setAttribute('aria-pressed', 'false');
				}
				if (jumperWrap) {
					jumperWrap.classList.remove('is-past-mode');
				}
			}
		}

		// Navigation: Prev / Next / Today / Ver eventos pasados / Month Jumper
		cal.querySelector('[data-efp-prev]')?.addEventListener('click', () => {
			clearPastMode();
			state.happening_now = 'no';
			state.month = Number(state.month) - 1;
			if (state.month < 1) {
				state.month = 12;
				state.year = Number(state.year) - 1;
			}
			syncJumpers();
			fetchCalendar(false);
		});

		cal.querySelector('[data-efp-next]')?.addEventListener('click', () => {
			clearPastMode();
			state.happening_now = 'no';
			state.month = Number(state.month) + 1;
			if (state.month > 12) {
				state.month = 1;
				state.year = Number(state.year) + 1;
			}
			syncJumpers();
			fetchCalendar(false);
		});

		cal.querySelector('[data-efp-today]')?.addEventListener('click', () => {
			clearPastMode();
			state.happening_now = 'no';
			const now = new Date();
			state.month = now.getMonth() + 1;
			state.year = now.getFullYear();
			syncJumpers();
			fetchCalendar(false);
		});

		pastBtn?.addEventListener('click', () => {
			const nextActive = state.past_only !== 'yes';
			state.past_only = nextActive ? 'yes' : 'no';
			if (nextActive) {
				state.happening_now = 'no';
			}
			pastBtn.classList.toggle('is-active', nextActive);
			pastBtn.setAttribute('aria-pressed', nextActive ? 'true' : 'false');
			if (jumperWrap) {
				jumperWrap.classList.toggle('is-past-mode', nextActive);
			}
			fetchCalendar(false);
		});

		monthSel?.addEventListener('change', () => {
			clearPastMode();
			state.happening_now = 'no';
			state.month = Number(monthSel.value);
			fetchCalendar(false);
		});

		yearSel?.addEventListener('change', () => {
			clearPastMode();
			state.happening_now = 'no';
			state.year = Number(yearSel.value);
			fetchCalendar(false);
		});

		// EventON-style collapsible filter drawer
		const filterToggleBtn = cal.querySelector('[data-efp-toggle-filters]');
		const filterDrawer = cal.querySelector('[data-efp-filters-drawer]');
		if (filterToggleBtn && filterDrawer) {
			filterToggleBtn.addEventListener('click', () => {
				const open = filterDrawer.hidden;
				filterDrawer.hidden = !open;
				filterToggleBtn.classList.toggle('is-open', open);
				filterToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}

		// View switcher
		cal.querySelectorAll('[data-efp-view]').forEach((btn) => {
			btn.addEventListener('click', () => {
				state.view = btn.dataset.efpView || 'list';
				cal.querySelectorAll('[data-efp-view]').forEach((b) => b.classList.toggle('is-active', b === btn));
				fetchCalendar(false);
			});
		});

		// Filters Plus (debounced search + selects)
		let searchTimer = null;
		cal.querySelectorAll('[data-efp-filter]').forEach((input) => {
			const key = input.dataset.efpFilter;
			if (input.type === 'search') {
				input.addEventListener('input', () => {
					clearTimeout(searchTimer);
					searchTimer = setTimeout(() => {
						state[key] = input.value.trim();
						fetchCalendar(false);
					}, 320);
				});
			} else {
				input.addEventListener('change', () => {
					state[key] = input.value;
					fetchCalendar(false);
				});
			}
		});

		// Load More
		loadMoreBtn?.addEventListener('click', () => {
			state.page = Number(loadMoreBtn.dataset.page || 1) + 1;
			fetchCalendar(true);
		});

		// Delegated clicks inside calendar body (Accordion, Modal, Local Timezone, Day Filter, Yearly Jump, Slider)
		cal.addEventListener('click', (e) => {
			const tzBtn = e.target.closest('.efp-local-tz-btn');
			if (tzBtn) {
				e.stopPropagation();
				handleLocalTimezoneButton(tzBtn);
				return;
			}

			const closeTrigger = e.target.closest('[data-efp-modal-close]');
			if (closeTrigger && modal) {
				modal.hidden = true;
				return;
			}

			const jumpBtn = e.target.closest('[data-efp-jump-month]');
			if (jumpBtn) {
				state.month = Number(jumpBtn.dataset.efpJumpMonth);
				state.year = Number(jumpBtn.dataset.efpJumpYear);
				state.view = 'fullcal';
				syncJumpers();
				cal.querySelectorAll('[data-efp-view]').forEach((b) => b.classList.toggle('is-active', b.dataset.efpView === 'fullcal'));
				fetchCalendar(false);
				return;
			}

			const dayBtn = e.target.closest('[data-efp-day]');
			if (dayBtn) {
				const selectedDay = dayBtn.dataset.efpDay;
				cal.querySelectorAll('[data-efp-day]').forEach((b) => b.classList.toggle('is-selected', b === dayBtn));
				cal.querySelectorAll('[data-efp-day]').forEach((b) => b.classList.toggle('is-active', b === dayBtn));
				cal.querySelectorAll('.efp-day-bucket').forEach((bucket) => {
					bucket.style.display = selectedDay === '0' || bucket.dataset.bucketDay === selectedDay ? '' : 'none';
				});
				return;
			}

			const slideNav = e.target.closest('[data-efp-slide-dir]');
			if (slideNav) {
				const track = slideNav.closest('[data-efp-slider]')?.querySelector('[data-efp-slider-track]');
				if (track) {
					track.scrollBy({ left: Number(slideNav.dataset.efpSlideDir) * 300, behavior: 'smooth' });
				}
				return;
			}

			const modalTrigger = e.target.closest('.efp-open-modal-trigger');
			if (modalTrigger) {
				openModal(modalTrigger.dataset.eventId, modalTrigger.dataset.lang);
				return;
			}

			const eventTop = e.target.closest('.efp-eventtop');
			if (eventTop && eventTop.tagName !== 'A') {
				const item = eventTop.closest('.efp-event-item');
				if (!item) return;
				const mode = item.dataset.interaction || 'accordion';
				if (mode === 'modal') {
					openModal(item.dataset.eventId, item.dataset.lang);
				} else {
					const card = item.querySelector('.efp-eventcard');
					if (card) {
						const opening = card.hidden;
						card.hidden = !opening;
						item.classList.toggle('is-open', opening);
						eventTop.setAttribute('aria-expanded', opening ? 'true' : 'false');
						if (opening) {
							setTimeout(() => initMaps(card), 50);
						}
					}
				}
			}
		});

		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && modal && !modal.hidden) {
				modal.hidden = true;
			}
		});

		initMaps(cal);
	});

	// Also support local timezone & mini-maps on single event pages
	document.querySelectorAll('.efp-single-event-wrap').forEach((singleWrap) => {
		initMaps(singleWrap);
		singleWrap.addEventListener('click', (e) => {
			const tzBtn = e.target.closest('.efp-local-tz-btn');
			if (tzBtn) handleLocalTimezoneButton(tzBtn);
		});
	});
})();

/**
 * EventFlow Pro — Phase 4 Interactive Modules (RSVP, Waitlist, Bookings, Seat Map, Wishlist, Polls, Action User)
 */
(function () {
	'use strict';

	const cfg = window.efpFront || { ajaxUrl: '', nonce: '' };

	// Delegated AJAX forms (RSVP, Waitlist, Bookings, Action User)
	document.addEventListener('submit', async (e) => {
		const form = e.target.closest('.efp-ajax-form');
		if (!form) return;
		e.preventDefault();

		const action = form.dataset.efpAction;
		if (!action) return;

		const feedback = form.querySelector('.efp-form-feedback');
		const submitBtn = form.querySelector('button[type="submit"]');
		if (submitBtn) submitBtn.disabled = true;

		const data = new FormData(form);
		data.append('action', action);
		data.append('nonce', cfg.nonce);

		try {
			const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: data });
			const json = await res.json();
			if (feedback) {
				feedback.hidden = false;
				feedback.className = 'efp-form-feedback ' + (json.success ? 'is-success' : 'is-error');
				feedback.textContent = (json.data && json.data.message) || 'Procesado.';
			}
			if (json.success) {
				form.reset();
			}
		} catch (err) {
			if (feedback) {
				feedback.hidden = false;
				feedback.className = 'efp-form-feedback is-error';
				feedback.textContent = 'Error de conexión. Intenta nuevamente.';
			}
		} finally {
			if (submitBtn) submitBtn.disabled = false;
		}
	});

	// Delegated clicks: Poll voting
	document.addEventListener('click', async (e) => {
		const pollBtn = e.target.closest('.efp-poll-option-btn');
		if (pollBtn) {
			const wrap = pollBtn.closest('[data-efp-poll]');
			const msgEl = wrap?.querySelector('[data-efp-poll-msg]');
			const body = new URLSearchParams({
				action: 'efp_vote_poll',
				nonce: cfg.nonce,
				event_id: wrap?.dataset.eventId || '',
				option_key: pollBtn.dataset.optionKey || '',
			});
			const res = await fetch(cfg.ajaxUrl, { method: 'POST', body });
			const json = await res.json();
			if (msgEl) {
				msgEl.hidden = false;
				msgEl.className = 'efp-form-feedback ' + (json.success ? 'is-success' : 'is-error');
				msgEl.textContent = (json.data && json.data.message) || '';
			}
			if (json.success && json.data && json.data.counts && wrap) {
				const counts = json.data.counts;
				const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);
				wrap.querySelectorAll('.efp-poll-option-btn').forEach((btn) => {
					const k = btn.dataset.optionKey;
					const c = Number(counts[k] || 0);
					const pct = total > 0 ? Math.round((c / total) * 100) : 0;
					const bar = btn.querySelector('.efp-poll-bar');
					const stat = btn.querySelector('.efp-poll-stat');
					if (bar) bar.style.width = pct + '%';
					if (stat) stat.textContent = pct + '% (' + c + ')';
				});
			}
		}
	});
})();

/**
 * EventFlow Pro — Phase 5 Interactive Modules (Live Countdown & Photos Plus Lightbox)
 */
(function () {
	'use strict';

	// 1. Live Countdown Ticker
	function tickCountdowns() {
		const now = Math.floor(Date.now() / 1000);
		document.querySelectorAll('[data-efp-countdown]').forEach((el) => {
			const target = parseInt(el.dataset.efpCountdown || '0', 10);
			let diff = Math.max(0, target - now);
			const d = Math.floor(diff / 86400);
			diff %= 86400;
			const h = Math.floor(diff / 3600);
			diff %= 3600;
			const m = Math.floor(diff / 60);
			const s = diff % 60;

			const setUnit = (u, val) => {
				const node = el.querySelector('[data-unit="' + u + '"]');
				if (node) node.textContent = String(val).padStart(2, '0');
			};
			setUnit('d', d);
			setUnit('h', h);
			setUnit('m', m);
			setUnit('s', s);
		});
	}

	tickCountdowns();
	setInterval(tickCountdowns, 1000);

	// 2. Photos Plus Native Lightbox
	document.addEventListener('click', (e) => {
		const thumb = e.target.closest('[data-efp-lightbox]');
		if (!thumb) return;
		const src = thumb.dataset.efpLightbox;
		if (!src) return;

		const overlay = document.createElement('div');
		overlay.className = 'efp-lightbox-overlay';
		overlay.innerHTML =
			'<div class="efp-lightbox-shell">' +
			'<button type="button" class="efp-modal-close efp-lightbox-close" aria-label="Cerrar">&times;</button>' +
			'<img src="' + src.replace(/"/g, '&quot;') + '" alt="" />' +
			'</div>';
		overlay.addEventListener('click', (ev) => {
			if (ev.target === overlay || ev.target.classList.contains('efp-lightbox-close')) {
				overlay.remove();
			}
		});
		document.body.appendChild(overlay);
	});
})();

/**
 * EventFlow Pro v1.1.0 (EventON 5.1.3 parity) — Frontend Enhancements
 * Auto-local timezone on load, Full-screen Expandable Map Lightbox, and Colored Category Filter Pills.
 */
(function () {
	'use strict';

	// 1. Auto-render local visitor timezone on load (EventON 5.1)
	function hydrateAutoLocalTimes(scope) {
		scope.querySelectorAll('.efp-local-tz-btn[data-auto-local="1"]').forEach((btn) => {
			if (btn.dataset.autoDone === '1') return;
			btn.dataset.autoDone = '1';
			btn.click();
		});
	}
	hydrateAutoLocalTimes(document);

	// 2. Colored Category Filter Pills -> sync with category filter select (EventON 5.0)
	document.addEventListener('click', (e) => {
		const pill = e.target.closest('[data-efp-cat-pill]');
		if (!pill) return;
		const cal = pill.closest('[data-efp-calendar]');
		if (!cal) return;
		const slug = pill.dataset.efpCatPill || '';
		cal.querySelectorAll('[data-efp-cat-pill]').forEach((p) => p.classList.toggle('is-active', p === pill));
		const catSelect = cal.querySelector('[data-efp-filter="category"]');
		if (catSelect) {
			catSelect.value = slug;
			catSelect.dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

	// 3. Expand Event Map in Full-Page Lightbox (EventON 5.0)
	document.addEventListener('click', (e) => {
		const btn = e.target.closest('[data-efp-expand-map]');
		if (!btn || typeof window.L === 'undefined') return;
		const lat = parseFloat(btn.dataset.lat || '');
		const lng = parseFloat(btn.dataset.lng || '');
		const title = btn.dataset.title || '';
		if (Number.isNaN(lat) || Number.isNaN(lng)) return;

		const overlay = document.createElement('div');
		overlay.className = 'efp-map-lightbox';
		overlay.innerHTML =
			'<div class="efp-map-lightbox-shell">' +
			'<button type="button" class="efp-map-lightbox-close" aria-label="Cerrar">&times;</button>' +
			'<div class="efp-map-lightbox-box">' +
			'<div class="efp-map-lightbox-canvas" style="width:100%;height:100%;"></div>' +
			'</div>' +
			'</div>';

		overlay.addEventListener('click', (ev) => {
			if (ev.target === overlay || ev.target.classList.contains('efp-map-lightbox-close')) {
				overlay.remove();
			}
		});

		document.body.appendChild(overlay);
		const canvas = overlay.querySelector('.efp-map-lightbox-canvas');
		const map = window.L.map(canvas).setView([lat, lng], 15);
		window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
			attribution: '&copy; OpenStreetMap contributors',
		}).addTo(map);
		window.L.marker([lat, lng]).addTo(map).bindPopup(title).openPopup();
	});

	// 4. Event Registration Modal (Boletin WP / Shortcode / Built-in Form)
	document.addEventListener('click', async (e) => {
		const regBtn = e.target.closest('[data-efp-open-reg]');
		if (!regBtn) return;
		e.preventDefault();
		e.stopPropagation();

		const eventId = regBtn.dataset.efpOpenReg || '';
		if (!eventId) return;

		const cfg = window.efpFront || { ajaxUrl: '', nonce: '' };
		let regModal = document.getElementById('efp-global-reg-modal');
		if (!regModal) {
			regModal = document.createElement('div');
			regModal.id = 'efp-global-reg-modal';
			regModal.className = 'efp-modal';
			regModal.setAttribute('role', 'dialog');
			regModal.setAttribute('aria-modal', 'true');
			regModal.innerHTML =
				'<div class="efp-modal-backdrop" data-efp-reg-close></div>' +
				'<div class="efp-modal-shell" style="max-width:600px;">' +
				'<button type="button" class="efp-modal-close" data-efp-reg-close aria-label="Cerrar">&times;</button>' +
				'<div class="efp-modal-dialog"><div class="efp-modal-content" data-efp-reg-content></div></div>' +
				'</div>';
			regModal.addEventListener('click', (ev) => {
				if (ev.target.closest('[data-efp-reg-close]')) {
					regModal.hidden = true;
				}
			});
			document.body.appendChild(regModal);
		}

		const contentEl = regModal.querySelector('[data-efp-reg-content]');
		if (contentEl) {
			contentEl.innerHTML = '<div style="padding:32px;text-align:center;">Cargando formulario de inscripción...</div>';
		}
		regModal.hidden = false;

		try {
			const payload = new URLSearchParams({
				action: 'efp_get_registration_form',
				nonce: cfg.nonce,
				event_id: eventId,
			});
			const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: payload });
			const json = await res.json();
			if (contentEl) {
				contentEl.innerHTML = (json.success && json.data && json.data.html)
					? json.data.html
					: '<div style="padding:24px;">No se pudo cargar el formulario de inscripción.</div>';
			}
		} catch (err) {
			if (contentEl) {
				contentEl.innerHTML = '<div style="padding:24px;">Error de conexión al cargar el formulario.</div>';
			}
		}
	});

	// 5. Full-Size Featured Image Zoom Lightbox
	document.addEventListener('click', (e) => {
		const zoomTrigger = e.target.closest('[data-efp-zoom-img]');
		if (!zoomTrigger) return;
		const src = zoomTrigger.dataset.efpZoomImg || '';
		if (!src) return;
		const alt = zoomTrigger.dataset.zoomAlt || '';

		const existing = document.getElementById('efp-img-lightbox');
		if (existing) existing.remove();

		const overlay = document.createElement('div');
		overlay.id = 'efp-img-lightbox';
		overlay.className = 'efp-img-lightbox';
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-modal', 'true');
		overlay.innerHTML =
			'<div class="efp-img-lightbox-shell">' +
			'<button type="button" class="efp-img-lightbox-close" aria-label="Cerrar">&times;</button>' +
			'<img src="' + src.replace(/"/g, '&quot;') + '" alt="' + alt.replace(/"/g, '&quot;') + '" />' +
			'</div>';

		const closeFn = () => {
			overlay.remove();
			document.removeEventListener('keydown', onEsc);
		};
		const onEsc = (ev) => {
			if (ev.key === 'Escape') closeFn();
		};
		overlay.addEventListener('click', (ev) => {
			if (ev.target === overlay || ev.target.closest('.efp-img-lightbox-close')) {
				closeFn();
			}
		});
		document.addEventListener('keydown', onEsc);
		document.body.appendChild(overlay);
	});
})();
