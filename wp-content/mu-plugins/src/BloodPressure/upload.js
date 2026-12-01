(() => {
	const form = document.querySelector('#pressure-upload');
	const dialog = document.querySelector('#photo-progress');
	if (typeof dialog.showModal !== 'function') {
		return;
	}

	const stage = dialog.querySelector('#photo-progress-stage');
	const progress = dialog.querySelector('progress');
	const cancelButton = dialog.querySelector('button');
	const notice = document.querySelector('#tracker-notice');
	const photoInput = form.elements.bpm_photo;
	const maxBytes = Number(form.elements.MAX_FILE_SIZE.value);
	const maxEdge = Number(form.dataset.maxEdge);
	let active = null;

	function showStage(message, value) {
		stage.textContent = message;
		if (value === undefined) {
			progress.removeAttribute('value');
		} else {
			progress.value = value;
		}
	}

	function showError(message) {
		notice.textContent = message;
		notice.classList.add('error');
		notice.setAttribute('role', 'alert');
		notice.hidden = false;
	}

	async function prepare(file) {
		const nativeFormat = ['image/jpeg', 'image/png', 'image/webp'].includes(file.type);
		const url = URL.createObjectURL(file);
		const image = new Image();
		try {
			image.src = url;
			try {
				await image.decode();
			} catch {
				// The server image editor may be able to decode a phone photo the browser cannot open.
				if (file.size <= maxBytes) {
					return file;
				}
				throw new Error('This photo is too large to send as-is. Try a JPEG or WebP version.');
			}

			const ratio = Math.min(1, maxEdge / Math.max(image.naturalWidth, image.naturalHeight));
			if (nativeFormat && ratio === 1 && file.size <= Math.min(maxBytes, 512 * 1024)) {
				return file;
			}

			const canvas = document.createElement('canvas');
			canvas.width = Math.max(1, Math.round(image.naturalWidth * ratio));
			canvas.height = Math.max(1, Math.round(image.naturalHeight * ratio));
			const context = canvas.getContext('2d');
			context.fillStyle = '#fff';
			context.fillRect(0, 0, canvas.width, canvas.height);
			context.imageSmoothingQuality = 'high';
			context.drawImage(image, 0, 0, canvas.width, canvas.height);

			const encode = (type, quality) => new Promise(resolve => canvas.toBlob(resolve, type, quality));
			let blob = await encode('image/webp', 0.88);
			if (blob?.type !== 'image/webp') {
				blob = await encode('image/jpeg', 0.88);
			}
			if (blob && blob.size > maxBytes) {
				blob = await encode(blob.type, 0.72);
			}
			if (nativeFormat && ratio === 1 && file.size <= maxBytes && (!blob || file.size <= blob.size)) {
				return file;
			}
			if (!blob || blob.size > maxBytes) {
				throw new Error('This photo is too large to send. Choose a smaller photo or crop it around the monitor.');
			}
			const extension = blob.type === 'image/webp' ? 'webp' : 'jpg';
			return new File([blob], 'monitor.' + extension, { type: blob.type });
		} finally {
			URL.revokeObjectURL(url);
		}
	}

	function send(photo, signal) {
		const data = new FormData(form);
		data.set(photoInput.name, photo);
		const request = new XMLHttpRequest();

		return new Promise((resolve, reject) => {
			request.upload.addEventListener('progress', event => {
				if (event.lengthComputable) {
					progress.value = 100 * event.loaded / event.total;
				}
			});
			request.upload.addEventListener('load', () => showStage('Analysing photo…'));
			request.addEventListener('load', () => resolve(request));
			request.addEventListener('abort', () => resolve(null));
			request.addEventListener('error', () => reject(new Error('The connection was interrupted. Try sending the photo again.')));
			request.addEventListener('timeout', () => reject(new Error('Photo analysis took too long. Try sending the photo again.')));
			signal.addEventListener('abort', () => request.abort(), { once: true });
			request.open('POST', form.action);
			request.timeout = 120000;
			request.send(data);
		});
	}

	cancelButton.addEventListener('click', () => active?.abort());
	dialog.addEventListener('cancel', event => {
		event.preventDefault();
		active?.abort();
	});

	form.addEventListener('submit', async event => {
		event.preventDefault();
		if (active || !photoInput.files.length) {
			return;
		}

		active = new AbortController();
		const { signal } = active;
		let review = null;
		notice.hidden = true;
		showStage('Preparing photo…');
		dialog.showModal();
		try {
			const photo = await prepare(photoInput.files[0]);
			if (signal.aborted) {
				return;
			}
			showStage('Sending photo…', 0);
			const response = await send(photo, signal);
			if (!response) {
				return;
			}
			if (response.status === 413) {
				throw new Error('The photo exceeds the server upload limit. Choose a smaller crop.');
			}
			if (response.status !== 200) {
				throw new Error('The photo could not be submitted. Reload the page and try again.');
			}
			const result = new DOMParser().parseFromString(response.responseText, 'text/html');
			if (result.querySelector('#review-title')) {
				review = result.querySelector('#reading-entry');
			} else {
				showError(result.querySelector('#tracker-notice')?.textContent.trim() || 'The photo could not be analysed. Reload the page and try again.');
			}
		} catch (error) {
			if (!signal.aborted) {
				showError(error.message);
			}
		} finally {
			dialog.close();
			active = null;
			if (review) {
				form.closest('#reading-entry').replaceWith(review);
				document.querySelector('#review-title').focus();
			} else if (!notice.hidden) {
				notice.focus();
			}
		}
	});
})();
