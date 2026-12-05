/* Llamly Free · Llamly > Llamly Pro (LLP-510).
   The demo video is a local cover and a link. Only after a click does this swap it for the youtube-nocookie iframe:
   opening the page loads nothing from outside. */
(function () {
	'use strict';
	document.querySelectorAll('[data-lp-video]').forEach(function (box) {
		var cover = box.querySelector('.lp-video__cover');
		if (!cover) return;
		cover.addEventListener('click', function (ev) {
			var src = box.getAttribute('data-lp-video') || '';
			if (src.indexOf('https://www.youtube-nocookie.com/embed/') !== 0) return; // keeps the plain link
			ev.preventDefault();
			var frame = document.createElement('iframe');
			frame.src = src;
			frame.title = box.getAttribute('data-lp-title') || '';
			frame.setAttribute('aria-label', frame.title);
			frame.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture; fullscreen');
			frame.setAttribute('allowfullscreen', '');
			frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
			box.replaceChildren(frame);
			box.classList.add('is-playing');
			frame.focus();
		});
	});
})();
