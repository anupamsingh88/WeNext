(() => {
  const login = document.getElementById('studentLoginForm');
  const recovery = document.getElementById('studentRecoverForm');
  const feedback = document.getElementById('feedback');
  const progress = document.getElementById('progress');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
  let busy = false;

  const scene = document.querySelector('.landscape');
  const motionToggle = scene.querySelector('.motion-toggle');
  const airspace = scene.querySelector('.airspace');
  let flight;

  function resetFlight() {
    flight?.cancel();
    flight = null;
    airspace.classList.remove('launching');
  }

  function launchPlane() {
    if (reducedMotion.matches || !scene.classList.contains('is-playing') || !airspace.animate) return;
    resetFlight();
    const plane = scene.querySelector('.plane').getBoundingClientRect();
    const area = airspace.getBoundingClientRect();
    // Keep the launch below the mobile heading, or bank around the desktop copy.
    const dx = area.right - plane.right;
    const dy = -plane.bottom - plane.width;
    const path = window.matchMedia('(max-width: 760px)').matches
      ? [{ transform: `translate(${innerWidth - plane.left + 40}px, ${-area.height * .48}px) rotate(18deg) scale(.7)` }]
      : [
          { transform: `translate(${dx * .77}px, -12px) rotate(4deg) scale(.9)`, offset: .62 },
          { transform: `translate(${dx}px, ${dy * .21}px) rotate(-27deg) scale(.8)`, offset: .76 },
          { transform: `translate(${dx + plane.width / 2}px, ${dy}px) rotate(-55deg) scale(.58)` }
        ];
    airspace.style.transformOrigin = (plane.left + plane.width / 2 - area.left) + 'px '
      + (plane.top + plane.height / 2 - area.top) + 'px';
    airspace.classList.add('launching');
    flight = airspace.animate([
      { transform: 'translate(0, 0) rotate(0) scale(1)', easing: 'ease-out' },
      { transform: 'translate(-8px, 3px) rotate(4deg) scale(.95)', offset: .19, easing: 'cubic-bezier(.5,0,.8,.45)' },
      ...path
    ], { duration: 650, fill: 'forwards' });
  }

  motionToggle.hidden = false;
  scene.classList.add('is-playing');
  motionToggle.addEventListener('click', () => {
    const playing = scene.classList.toggle('is-playing');
    if (!playing) resetFlight();
    motionToggle.setAttribute('aria-label', playing ? 'Pause animation' : 'Play animation');
  });
  reducedMotion.addEventListener?.('change', resetFlight);

  document.querySelectorAll('[data-switch]').forEach(link => {
    link.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (busy) return;
      const next = login.hidden ? login : recovery;
      feedback.hidden = true;
      login.hidden = next !== login;
      recovery.hidden = next !== recovery;
      next.querySelector('input[required]').focus();
      history.replaceState(null, '', link.href);
    });
  });

  if (!window.fetch || !window.AbortController) return;

  function showMessage(message, isError) {
    feedback.setAttribute('role', isError ? 'alert' : 'status');
    feedback.textContent = message;
    feedback.hidden = false;
    feedback.focus({ preventScroll: true });
    feedback.scrollIntoView({ block: 'nearest' });
  }

  async function submit(event) {
    event.preventDefault();
    if (busy) return;

    const form = event.currentTarget;
    const button = form.querySelector('button');
    const label = button.querySelector('span');
    const original = label.textContent;
    const data = new FormData(form);
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 30000);
    busy = true;
    feedback.hidden = true;
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('input[required]').forEach(input => input.readOnly = true);
    button.disabled = true;
    button.dataset.state = 'pending';
    label.textContent = progress.textContent = button.dataset.pending;

    try {
      // Send immediately. Keep fast responses from flashing the spinner for a single frame.
      const [response] = await Promise.all([
        fetch(form.getAttribute('action'), {
          method: 'POST',
          headers: { Accept: 'application/json' },
          body: data,
          signal: controller.signal
        }),
        wait(reducedMotion.matches ? 0 : 320)
      ]);
      if (!response.ok) throw new Error('Request failed');
      const result = await response.json();
      if (form === login && result.signedIn === true) {
        button.dataset.state = 'success';
        label.textContent = progress.textContent = 'Signed in';
        try {
          launchPlane();
          if (flight) await flight.finished;
          else if (!reducedMotion.matches) await wait(650);
        } catch {
          // Pausing or cancelling the animation must not interrupt sign-in.
        }
        window.location.replace('student/dashboard');
        return;
      }
      if (!result.error && !result.message) throw new Error('Unexpected response');
      showMessage(result.error || result.message, Boolean(result.error));
    } catch {
      showMessage('We couldn’t confirm your request. Check your connection and try again.', true);
    } finally {
      clearTimeout(timeout);
      if (button.dataset.state !== 'success') {
        busy = false;
        form.removeAttribute('aria-busy');
        form.querySelectorAll('input[required]').forEach(input => input.readOnly = false);
        button.disabled = false;
        delete button.dataset.state;
        label.textContent = original;
        progress.textContent = '';
      }
    }
  }

  login.addEventListener('submit', submit);
  recovery.addEventListener('submit', submit);
})();
