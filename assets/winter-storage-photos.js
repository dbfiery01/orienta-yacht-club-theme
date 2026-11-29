/* Winter Storage Photos: full-size photo viewer (prev/next, keys, swipe). */
(function () {
	var links = [].slice.call(document.querySelectorAll('[data-wsp-full]'));
	if (!links.length) return;
	var idx = 0, lastFocus = null, startX = null;

	var lb = document.createElement('div');
	lb.className = 'wsp-lb';
	lb.hidden = true;
	lb.setAttribute('role', 'dialog');
	lb.setAttribute('aria-modal', 'true');
	lb.setAttribute('aria-label', 'Photo viewer');
	lb.innerHTML =
		'<span class="wsp-lb__count" aria-live="polite"></span>' +
		'<button type="button" class="wsp-lb__btn wsp-lb__close" aria-label="Close">&times;</button>' +
		'<button type="button" class="wsp-lb__btn wsp-lb__prev" aria-label="Previous photo">&#8249;</button>' +
		'<img class="wsp-lb__img no-lazyload skip-lazy" alt="">' +
		'<div class="wsp-lb__cap"></div>' +
		'<button type="button" class="wsp-lb__btn wsp-lb__next" aria-label="Next photo">&#8250;</button>';
	document.body.appendChild(lb);
	var img = lb.querySelector('.wsp-lb__img'), cap = lb.querySelector('.wsp-lb__cap'), count = lb.querySelector('.wsp-lb__count');

	function show(i) {
		idx = (i + links.length) % links.length;
		var a = links[idx];
		img.src = a.getAttribute('href');
		img.alt = a.getAttribute('data-caption') || '';
		cap.innerHTML = '';
		var b = document.createElement('b');
		b.textContent = a.getAttribute('data-date') || '';
		cap.appendChild(b);
		cap.appendChild(document.createTextNode(' - ' + (a.getAttribute('data-caption') || '')));
		count.textContent = (idx + 1) + ' / ' + links.length;
		// Warm the next photo.
		var n = new Image();
		n.src = links[(idx + 1) % links.length].getAttribute('href');
	}
	function open(i) {
		lastFocus = document.activeElement;
		show(i);
		lb.hidden = false;
		document.body.classList.add('wsp-lb-open');
		lb.querySelector('.wsp-lb__close').focus();
	}
	function close() {
		lb.hidden = true;
		document.body.classList.remove('wsp-lb-open');
		img.removeAttribute('src');
		if (lastFocus) lastFocus.focus();
	}

	links.forEach(function (a, i) {
		a.addEventListener('click', function (e) { e.preventDefault(); open(i); });
	});
	lb.querySelector('.wsp-lb__close').addEventListener('click', close);
	lb.querySelector('.wsp-lb__prev').addEventListener('click', function () { show(idx - 1); });
	lb.querySelector('.wsp-lb__next').addEventListener('click', function () { show(idx + 1); });
	lb.addEventListener('click', function (e) { if (e.target === lb) close(); });
	document.addEventListener('keydown', function (e) {
		if (lb.hidden) return;
		if (e.key === 'Escape') close();
		else if (e.key === 'ArrowLeft') show(idx - 1);
		else if (e.key === 'ArrowRight') show(idx + 1);
		else if (e.key === 'Tab') {
			var f = [].slice.call(lb.querySelectorAll('button'));
			var k = f.indexOf(document.activeElement);
			e.preventDefault();
			f[(k + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
		}
	});
	img.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
	img.addEventListener('touchend', function (e) {
		if (startX === null) return;
		var dx = e.changedTouches[0].clientX - startX;
		startX = null;
		if (Math.abs(dx) > 40) show(idx + (dx < 0 ? 1 : -1));
	});
})();
