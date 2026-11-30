// Таймер у Web Worker не «засинає» у фонових вкладках так сильно, як setInterval на сторінці.
setInterval(function () { postMessage('tick'); }, 15000);
