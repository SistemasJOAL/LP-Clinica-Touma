/* Hospital Clinica Touma - comportamiento de la landing */
(function () {
  'use strict';
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Año del footer */
  var year = document.getElementById('year');
  if (year) year.textContent = String(new Date().getFullYear());

  /* Hero: alterna las fotos cada 5 minutos, sin indicador */
  var heroSlides = document.querySelectorAll('.hero-slide');
  if (heroSlides.length > 1) {
    var heroIndex = 0;
    window.setInterval(function () {
      heroSlides[heroIndex].classList.remove('is-active');
      heroIndex = (heroIndex + 1) % heroSlides.length;
      heroSlides[heroIndex].classList.add('is-active');
    }, 300000);
  }

  /* Header con sombra al hacer scroll */
  var header = document.querySelector('.site-header');
  function onScrollHeader() {
    if (!header) return;
    header.classList.toggle('scrolled', window.scrollY > 8);
  }
  onScrollHeader();
  window.addEventListener('scroll', onScrollHeader, { passive: true });

  /* Menú móvil */
  var toggle = document.querySelector('.menu-toggle');
  var panel = document.getElementById('mobile-panel');
  function closeMenu() {
    if (!toggle || !panel) return;
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-label', 'Abrir menú de navegación');
    panel.classList.remove('open');
    document.body.classList.remove('menu-open');
  }
  function openMenu() {
    if (!toggle || !panel) return;
    toggle.setAttribute('aria-expanded', 'true');
    toggle.setAttribute('aria-label', 'Cerrar menú de navegación');
    panel.classList.add('open');
    document.body.classList.add('menu-open');
  }
  if (toggle && panel) {
    toggle.addEventListener('click', function () {
      toggle.getAttribute('aria-expanded') === 'true' ? closeMenu() : openMenu();
    });
    panel.querySelectorAll('a').forEach(function (link) {
      link.addEventListener('click', closeMenu);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && panel.classList.contains('open')) {
        closeMenu();
        toggle.focus();
      }
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 900 && panel.classList.contains('open')) closeMenu();
    });
  }

  /* Acordeón FAQ */
  var faqButtons = Array.prototype.slice.call(document.querySelectorAll('.faq-q'));
  faqButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var item = btn.closest('.faq-item');
      var isOpen = btn.getAttribute('aria-expanded') === 'true';
      faqButtons.forEach(function (other) {
        if (other === btn) return;
        other.setAttribute('aria-expanded', 'false');
        other.closest('.faq-item').classList.remove('open');
      });
      btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
      item.classList.toggle('open', !isOpen);
    });
  });

  /* Contadores */
  var counters = document.querySelectorAll('[data-count]');
  function runCounter(el) {
    var target = parseInt(el.getAttribute('data-count'), 10);
    if (isNaN(target)) return;
    if (reduceMotion) { el.textContent = String(target); return; }
    var duration = 1200;
    var start = null;
    function step(ts) {
      if (start === null) start = ts;
      var progress = Math.min((ts - start) / duration, 1);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = String(Math.round(target * eased));
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }
  if ('IntersectionObserver' in window) {
    var counterObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          runCounter(entry.target);
          counterObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.6 });
    counters.forEach(function (el) { counterObserver.observe(el); });
  }

  /* Aparición suave de secciones */
  var revealItems = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && !reduceMotion) {
    var revealObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          revealObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
    revealItems.forEach(function (el) { revealObserver.observe(el); });
  } else {
    revealItems.forEach(function (el) { el.classList.add('is-visible'); });
  }

  /* Barra CTA móvil */
  var mobileCta = document.getElementById('mobile-cta');
  var hero = document.getElementById('inicio');
  function updateMobileCta() {
    if (!mobileCta || !hero) return;
    var pastHero = window.scrollY > hero.offsetHeight * 0.55;
    mobileCta.classList.toggle('show', pastHero);
  }
  updateMobileCta();
  window.addEventListener('scroll', updateMobileCta, { passive: true });

  /* Al llegar al formulario de contacto, la barra fija estorba: se oculta */
  var contactSection = document.getElementById('contacto');
  var contactInView = false;
  if (contactSection && mobileCta && 'IntersectionObserver' in window) {
    var contactObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        contactInView = entry.isIntersecting;
        mobileCta.classList.toggle('is-hidden', contactInView);
      });
    }, { threshold: 0.08 });
    contactObserver.observe(contactSection);
  }

  /* El botón flotante se retira en contacto y footer para no tapar enlaces */
  var floatBtn = document.querySelector('.whatsapp-float');
  if (floatBtn && 'IntersectionObserver' in window) {
    var footerEl = document.querySelector('.site-footer');
    var floatZones = new Map();
    var floatObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) { floatZones.set(entry.target, entry.isIntersecting); });
      var hide = false;
      floatZones.forEach(function (visible) { if (visible) hide = true; });
      floatBtn.classList.toggle('is-hidden', hide);
    }, { threshold: 0.05 });
    [contactSection, footerEl].forEach(function (el) { if (el) floatObserver.observe(el); });
  }

  /* Oculta la barra fija al escribir en el formulario */
  var form = document.getElementById('appointment-form');
  if (form && mobileCta) {
    form.addEventListener('focusin', function () { mobileCta.classList.add('is-hidden'); });
    form.addEventListener('focusout', function () {
      window.setTimeout(function () {
        if (!form.contains(document.activeElement) && !contactInView) mobileCta.classList.remove('is-hidden');
      }, 80);
    });
  }

  /* Formulario de cita: envía a enviar.php y confirma en pantalla */
  if (form) {
    var success = document.getElementById('form-success');
    var successName = document.getElementById('success-name');
    var successPhone = document.getElementById('success-phone');
    var resetBtn = document.getElementById('reset-form');
    var formError = document.getElementById('form-error');

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!form.checkValidity()) {
        form.reportValidity();
        return;
      }
      var data = new FormData(form);
      var btn = form.querySelector('[type="submit"]');
      if (formError) formError.hidden = true;
      if (btn) btn.disabled = true;

      fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } })
        .then(function (res) {
          return res.json().then(function (json) {
            if (!res.ok || !json.ok) throw new Error('envio');
            return json;
          });
        })
        .then(function () {
          if (successName) successName.textContent = (data.get('nombre') || 'paciente').toString().trim().split(' ')[0];
          if (successPhone) successPhone.textContent = (data.get('telefono') || '').toString().trim();
          form.hidden = true;
          var card = form.closest('.form-card');
          if (card) card.classList.add('is-success');
          if (success) {
            success.hidden = false;
            success.focus({ preventScroll: true });
            success.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
          }
        })
        .catch(function () {
          if (formError) {
            formError.hidden = false;
            formError.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'center' });
          }
        })
        .then(function () {
          if (btn) btn.disabled = false;
        });
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        form.reset();
        form.hidden = false;
        var card = form.closest('.form-card');
        if (card) card.classList.remove('is-success');
        if (success) success.hidden = true;
        var firstField = form.querySelector('input, select, textarea');
        if (firstField) firstField.focus();
      });
    }
  }

  /* Enlace activo en la navegación de escritorio */
  var sections = document.querySelectorAll('main section[id]');
  var navLinks = document.querySelectorAll('.desktop-nav a[href^="#"]');
  if ('IntersectionObserver' in window && sections.length) {
    var navObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var id = '#' + entry.target.id;
        navLinks.forEach(function (link) {
          link.classList.toggle('active', link.getAttribute('href') === id);
        });
      });
    }, { rootMargin: '-40% 0px -50% 0px' });
    sections.forEach(function (section) { navObserver.observe(section); });
  }
})();
