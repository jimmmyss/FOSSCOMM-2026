/* The status bar's clock: the time left until the event starts — and once it
 * has started, the time since, counting up with a minus in front
 * (-0D 3H 12M 5S). Same units and spacing either side of zero, so the bar
 * reads the same way before and after. */
const el = document.querySelector('[data-fc-countdown-clock]')
if (el && window.FC_DATA && window.FC_DATA.eventStart) {
  const target = new Date(window.FC_DATA.eventStart).getTime()
  if (!Number.isNaN(target)) {
    const tick = () => {
      const left = target - Date.now()
      const diff = Math.abs(left)
      const days = Math.floor(diff / 86400000)
      const hours = Math.floor((diff / 3600000) % 24)
      const mins = Math.floor((diff / 60000) % 60)
      const secs = Math.floor((diff / 1000) % 60)
      el.textContent = `${left < 0 && diff >= 1000 ? '-' : ''}${days}D ${hours}H ${mins}M ${secs}S`
    }
    tick()
    // on the second, so every digit turns over together with the clock
    setTimeout(() => { tick(); setInterval(tick, 1000) }, 1000 - (Date.now() % 1000))
  }
}
