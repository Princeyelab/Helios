/**
 * Système UI/UX Moderne - Helios
 * Gestion du thème, animations et interactions
 */

class ModernUI {
  constructor() {
    this.theme = localStorage.getItem('theme') || 'light';
    this.init();
  }

  init() {
    this.setupTheme();
    this.setupAnimations();
    this.setupInteractions();
    this.createParticles();
    this.setupScrollEffects();
    this.setupTooltips();
    this.initializeComponents();
  }

  /**
   * Gestion du thème clair/sombre
   */
  setupTheme() {
    // Appliquer le thème sauvegardé
    document.documentElement.setAttribute('data-theme', this.theme);

    // Créer le bouton toggle
    this.createThemeToggle();

    // Transition douce entre les thèmes
    document.documentElement.style.transition = 'background-color 0.3s ease, color 0.3s ease';
  }

  createThemeToggle() {
    const toggleBtn = document.createElement('button');
    toggleBtn.className = 'theme-toggle';
    toggleBtn.innerHTML = this.theme === 'light' ? '🌙' : '☀️';
    toggleBtn.style.cssText = `
      position: fixed;
      top: 20px;
      right: 20px;
      z-index: 9999;
      width: 50px;
      height: 50px;
      border-radius: 50%;
      border: none;
      background: var(--glass-bg);
      backdrop-filter: blur(10px);
      font-size: 24px;
      cursor: pointer;
      transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
      box-shadow: var(--shadow-lg);
    `;

    toggleBtn.addEventListener('click', () => this.toggleTheme());
    document.body.appendChild(toggleBtn);

    // Animation d'entrée
    setTimeout(() => {
      toggleBtn.style.animation = 'bounceIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1)';
    }, 100);
  }

  toggleTheme() {
    this.theme = this.theme === 'light' ? 'dark' : 'light';
    localStorage.setItem('theme', this.theme);

    // Animation de rotation
    const toggleBtn = document.querySelector('.theme-toggle');
    toggleBtn.style.transform = 'rotate(360deg) scale(0.8)';

    setTimeout(() => {
      document.documentElement.setAttribute('data-theme', this.theme);
      toggleBtn.innerHTML = this.theme === 'light' ? '🌙' : '☀️';
      toggleBtn.style.transform = 'rotate(0deg) scale(1)';
    }, 300);

    // Effet de vague
    this.createRippleEffect(toggleBtn);
  }

  /**
   * Création de particules flottantes
   */
  createParticles() {
    const particlesContainer = document.createElement('div');
    particlesContainer.className = 'particles';
    document.body.appendChild(particlesContainer);

    for (let i = 0; i < 50; i++) {
      const particle = document.createElement('div');
      particle.className = 'particle';
      particle.style.cssText = `
        left: ${Math.random() * 100}%;
        animation-delay: ${Math.random() * 20}s;
        animation-duration: ${15 + Math.random() * 10}s;
      `;
      particlesContainer.appendChild(particle);
    }
  }

  /**
   * Effets de scroll
   */
  setupScrollEffects() {
    let lastScroll = 0;

    window.addEventListener('scroll', () => {
      const currentScroll = window.pageYOffset;
      const navbar = document.querySelector('.navbar-modern');

      if (navbar) {
        // Ajouter classe scrolled
        if (currentScroll > 50) {
          navbar.classList.add('scrolled');
        } else {
          navbar.classList.remove('scrolled');
        }

        // Hide/Show navbar on scroll
        if (currentScroll > lastScroll && currentScroll > 100) {
          navbar.style.transform = 'translateY(-100%)';
        } else {
          navbar.style.transform = 'translateY(0)';
        }
      }

      lastScroll = currentScroll;

      // Parallax effect
      const parallaxElements = document.querySelectorAll('[data-parallax]');
      parallaxElements.forEach(el => {
        const speed = el.dataset.parallax || 0.5;
        el.style.transform = `translateY(${currentScroll * speed}px)`;
      });
    });
  }

  /**
   * Animations d'entrée pour les éléments
   */
  setupAnimations() {
    // Observer pour les animations au scroll
    const observerOptions = {
      threshold: 0.1,
      rootMargin: '0px 0px -50px 0px'
    };

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('animate-in');
          observer.unobserve(entry.target);
        }
      });
    }, observerOptions);

    // Observer tous les éléments avec data-animate
    document.querySelectorAll('[data-animate]').forEach(el => {
      observer.observe(el);
    });

    // Ajouter les classes d'animation
    this.addAnimationClasses();
  }

  addAnimationClasses() {
    // Cards
    document.querySelectorAll('.card, .card-glass').forEach((card, index) => {
      card.style.opacity = '0';
      card.style.animation = `slideUp 0.5s ${index * 0.1}s forwards cubic-bezier(0.34, 1.56, 0.64, 1)`;
    });

    // Liste items
    document.querySelectorAll('.list-item, .table-modern tbody tr').forEach((item, index) => {
      item.classList.add('stagger-item');
      item.style.animationDelay = `${index * 50}ms`;
    });

    // Boutons
    document.querySelectorAll('.btn-modern').forEach(btn => {
      btn.addEventListener('mouseenter', (e) => this.createRippleEffect(e.target));
    });
  }

  /**
   * Interactions et micro-animations
   */
  setupInteractions() {
    // Hover effects pour les cards
    document.querySelectorAll('.card-glass').forEach(card => {
      card.addEventListener('mouseenter', (e) => {
        this.tiltEffect(e.target);
      });

      card.addEventListener('mouseleave', (e) => {
        e.target.style.transform = 'perspective(1000px) rotateY(0) rotateX(0)';
      });
    });

    // Click ripple effect
    document.addEventListener('click', (e) => {
      if (e.target.matches('.btn-modern, .clickable')) {
        this.createRippleEffect(e.target, e);
      }
    });

    // Smooth anchor scrolling
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
      anchor.addEventListener('click', (e) => {
        e.preventDefault();
        const target = document.querySelector(anchor.getAttribute('href'));
        if (target) {
          target.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
        }
      });
    });

    // Magnetic buttons
    this.setupMagneticButtons();
  }

  /**
   * Effet de tilt 3D
   */
  tiltEffect(element) {
    element.addEventListener('mousemove', (e) => {
      const rect = element.getBoundingClientRect();
      const x = e.clientX - rect.left;
      const y = e.clientY - rect.top;

      const centerX = rect.width / 2;
      const centerY = rect.height / 2;

      const rotateX = (y - centerY) / 10;
      const rotateY = (centerX - x) / 10;

      element.style.transform = `perspective(1000px) rotateY(${rotateY}deg) rotateX(${rotateX}deg) scale(1.02)`;
    });
  }

  /**
   * Effet ripple
   */
  createRippleEffect(element, event) {
    const ripple = document.createElement('span');
    ripple.className = 'ripple';

    const rect = element.getBoundingClientRect();
    const size = Math.max(rect.width, rect.height);

    ripple.style.cssText = `
      position: absolute;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.5);
      width: ${size}px;
      height: ${size}px;
      pointer-events: none;
      transform: scale(0);
      animation: ripple-animation 0.6s ease-out;
    `;

    if (event) {
      ripple.style.left = `${event.clientX - rect.left - size / 2}px`;
      ripple.style.top = `${event.clientY - rect.top - size / 2}px`;
    } else {
      ripple.style.left = '50%';
      ripple.style.top = '50%';
      ripple.style.transform = 'translate(-50%, -50%) scale(0)';
    }

    element.style.position = 'relative';
    element.style.overflow = 'hidden';
    element.appendChild(ripple);

    setTimeout(() => ripple.remove(), 600);
  }

  /**
   * Boutons magnétiques
   */
  setupMagneticButtons() {
    document.querySelectorAll('[data-magnetic]').forEach(btn => {
      btn.addEventListener('mousemove', (e) => {
        const rect = btn.getBoundingClientRect();
        const x = e.clientX - rect.left - rect.width / 2;
        const y = e.clientY - rect.top - rect.height / 2;

        btn.style.transform = `translate(${x * 0.3}px, ${y * 0.3}px)`;
      });

      btn.addEventListener('mouseleave', () => {
        btn.style.transform = 'translate(0, 0)';
      });
    });
  }

  /**
   * Tooltips
   */
  setupTooltips() {
    document.querySelectorAll('[data-tooltip]').forEach(element => {
      const tooltip = document.createElement('div');
      tooltip.className = 'tooltip-modern';
      tooltip.textContent = element.dataset.tooltip;
      document.body.appendChild(tooltip);

      element.addEventListener('mouseenter', (e) => {
        const rect = e.target.getBoundingClientRect();
        tooltip.style.left = `${rect.left + rect.width / 2 - tooltip.offsetWidth / 2}px`;
        tooltip.style.top = `${rect.bottom + 10}px`;
        tooltip.classList.add('show');
      });

      element.addEventListener('mouseleave', () => {
        tooltip.classList.remove('show');
      });
    });
  }

  /**
   * Initialisation des composants
   */
  initializeComponents() {
    // Progress bars animées
    document.querySelectorAll('.progress-bar').forEach(bar => {
      const value = bar.dataset.value || 0;
      setTimeout(() => {
        bar.style.width = `${value}%`;
      }, 100);
    });

    // Compteurs animés
    this.animateCounters();

    // Typing effect
    this.setupTypingEffect();

    // Notification toast
    this.setupNotifications();
  }

  /**
   * Animation des compteurs
   */
  animateCounters() {
    document.querySelectorAll('[data-counter]').forEach(counter => {
      const target = parseInt(counter.dataset.counter);
      const duration = 2000;
      const step = target / (duration / 16);
      let current = 0;

      const updateCounter = () => {
        current += step;
        if (current < target) {
          counter.textContent = Math.round(current).toLocaleString();
          requestAnimationFrame(updateCounter);
        } else {
          counter.textContent = target.toLocaleString();
        }
      };

      // Start animation when visible
      const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting) {
          updateCounter();
          observer.disconnect();
        }
      });

      observer.observe(counter);
    });
  }

  /**
   * Effet de typing
   */
  setupTypingEffect() {
    document.querySelectorAll('[data-typing]').forEach(element => {
      const text = element.dataset.typing;
      const speed = parseInt(element.dataset.speed) || 100;
      let index = 0;

      element.textContent = '';

      const type = () => {
        if (index < text.length) {
          element.textContent += text.charAt(index);
          index++;
          setTimeout(type, speed);
        }
      };

      // Start when visible
      const observer = new IntersectionObserver((entries) => {
        if (entries[0].isIntersecting) {
          type();
          observer.disconnect();
        }
      });

      observer.observe(element);
    });
  }

  /**
   * Système de notifications
   */
  setupNotifications() {
    window.showNotification = (message, type = 'info', duration = 3000) => {
      const notification = document.createElement('div');
      notification.className = `notification notification-${type} slide-in-right`;
      notification.innerHTML = `
        <div class="notification-content">
          <span class="notification-icon">${this.getNotificationIcon(type)}</span>
          <span class="notification-message">${message}</span>
        </div>
        <button class="notification-close">&times;</button>
      `;

      // Styles
      notification.style.cssText = `
        position: fixed;
        top: 80px;
        right: 20px;
        padding: 16px 20px;
        background: var(--glass-bg);
        backdrop-filter: blur(10px);
        border-radius: 12px;
        box-shadow: var(--shadow-lg);
        z-index: 5000;
        min-width: 300px;
        animation: slideInRight 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
      `;

      document.body.appendChild(notification);

      // Close button
      notification.querySelector('.notification-close').addEventListener('click', () => {
        notification.style.animation = 'slideOutRight 0.3s ease-out';
        setTimeout(() => notification.remove(), 300);
      });

      // Auto remove
      setTimeout(() => {
        if (notification.parentElement) {
          notification.style.animation = 'slideOutRight 0.3s ease-out';
          setTimeout(() => notification.remove(), 300);
        }
      }, duration);
    };
  }

  getNotificationIcon(type) {
    const icons = {
      success: '✅',
      error: '❌',
      warning: '⚠️',
      info: 'ℹ️'
    };
    return icons[type] || icons.info;
  }
}

// Animations CSS additionnelles
const styleSheet = document.createElement('style');
styleSheet.textContent = `
  @keyframes bounceIn {
    0% {
      transform: scale(0.3);
      opacity: 0;
    }
    50% {
      transform: scale(1.1);
    }
    100% {
      transform: scale(1);
      opacity: 1;
    }
  }

  @keyframes slideInRight {
    from {
      transform: translateX(100%);
      opacity: 0;
    }
    to {
      transform: translateX(0);
      opacity: 1;
    }
  }

  @keyframes slideOutRight {
    from {
      transform: translateX(0);
      opacity: 1;
    }
    to {
      transform: translateX(100%);
      opacity: 0;
    }
  }

  @keyframes ripple-animation {
    to {
      transform: scale(4);
      opacity: 0;
    }
  }

  .notification {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
  }

  .notification-content {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .notification-close {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    opacity: 0.5;
    transition: opacity 0.2s;
  }

  .notification-close:hover {
    opacity: 1;
  }

  .notification-success {
    border-left: 4px solid var(--success);
  }

  .notification-error {
    border-left: 4px solid var(--danger);
  }

  .notification-warning {
    border-left: 4px solid var(--warning);
  }

  .notification-info {
    border-left: 4px solid var(--info);
  }
`;
document.head.appendChild(styleSheet);

// Initialiser quand le DOM est chargé
document.addEventListener('DOMContentLoaded', () => {
  window.modernUI = new ModernUI();
});

// Export pour utilisation externe
if (typeof module !== 'undefined' && module.exports) {
  module.exports = ModernUI;
}