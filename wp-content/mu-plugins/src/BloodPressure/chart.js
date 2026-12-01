(() => {
	const chart = document.querySelector('#pressure-chart');
	const canvas = chart.querySelector('canvas');
	const context = canvas.getContext('2d');
	if (!context) {
		return;
	}

	const days = Number(canvas.dataset.days);
	const readings = Array.from(document.querySelector('#pressure-readings').tBodies[0].rows, ({ cells }) => ({
		day: Number(cells[0].querySelector('time').dateTime.slice(-2)),
		systolic: Number(cells[1].textContent),
		diastolic: Number(cells[2].textContent),
	}));

	let lowest = Infinity;
	let highest = -Infinity;
	for (const { systolic, diastolic } of readings) {
		lowest = Math.min(lowest, systolic, diastolic);
		highest = Math.max(highest, systolic, diastolic);
	}
	const step = Math.ceil((highest - lowest + 10) / 50) * 10;
	const minimum = Math.max(0, Math.floor((lowest - 5) / step) * step);
	const maximum = Math.ceil((highest + 5) / step) * step;

	function draw() {
		const { width, height } = canvas.getBoundingClientRect();
		const scale = window.devicePixelRatio || 1;
		canvas.width = Math.round(width * scale);
		canvas.height = Math.round(height * scale);
		context.scale(scale, scale);

		const left = 34;
		const right = width - 16;
		const top = 10;
		const bottom = height - 46;
		const x = day => left + (day - 1) * (right - left) / (days - 1);
		const y = value => bottom - (value - minimum) * (bottom - top) / (maximum - minimum);

		context.font = '12px system-ui, sans-serif';
		context.fillStyle = '#46565c';
		context.strokeStyle = '#d7e0e1';
		context.textAlign = 'right';
		context.textBaseline = 'middle';
		for (let value = minimum; value <= maximum; value += step) {
			const gridY = y(value);
			context.beginPath();
			context.moveTo(left, gridY);
			context.lineTo(right, gridY);
			context.stroke();
			context.fillText(value, left - 6, gridY);
		}

		const ticks = width < 420 ? [1, 10, 20, days] : [1, 5, 10, 15, 20, 25, days];
		context.textAlign = 'center';
		context.textBaseline = 'top';
		for (const day of ticks) {
			context.fillText(day, x(day), bottom + 10);
		}
		context.fillText('Day of month', (left + right) / 2, bottom + 28);

		for (const reading of readings) {
			const position = x(reading.day);
			const diastolic = y(reading.diastolic);
			context.fillStyle = '#365899';
			context.beginPath();
			context.moveTo(position, diastolic - 5);
			context.lineTo(position + 5, diastolic);
			context.lineTo(position, diastolic + 5);
			context.lineTo(position - 5, diastolic);
			context.fill();

			context.fillStyle = '#075a56';
			context.beginPath();
			context.arc(position, y(reading.systolic), 4, 0, 2 * Math.PI);
			context.fill();
		}
	}

	chart.hidden = false;
	draw();
	new ResizeObserver(draw).observe(canvas);
})();
