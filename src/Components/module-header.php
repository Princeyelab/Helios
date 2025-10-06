<?php
/**
 * Composant Header Réutilisable pour tous les modules
 *
 * Variables requises:
 * - $moduleTitle : Titre du module (ex: "Dashboard", "Utilisateurs", etc.)
 * - $moduleIcon : Icône Bootstrap Icons (ex: "bi-speedometer2")
 * - $moduleActions : HTML des boutons d'actions à droite (optionnel)
 */
?>

<style>
    .module-header {
        background: rgba(255, 255, 255, 0.08);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 24px;
        padding: 1.75rem 2rem;
        margin-bottom: 2rem;
        position: relative;
        overflow: hidden;
    }

    .module-header::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: linear-gradient(90deg, #00bfff, #0080ff);
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .module-header:hover::before {
        opacity: 1;
    }

    .module-header-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .module-header-left {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .module-header-icon {
        width: 48px;
        height: 48px;
        background: linear-gradient(135deg, #667eea, #764ba2);
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        color: white;
    }

    .module-header-title {
        font-size: 1.75rem;
        font-weight: 700;
        color: rgba(255, 255, 255, 0.95);
        margin: 0;
        letter-spacing: -0.02em;
    }

    .module-header-actions {
        display: flex;
        gap: 0.75rem;
        align-items: center;
    }

    /* Notification Button */
    .notification-btn {
        width: 48px;
        height: 48px;
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.08);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border: 1px solid rgba(255, 255, 255, 0.1);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        position: relative;
        cursor: pointer;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        font-size: 1.2rem;
    }

    .notification-btn:hover {
        transform: translateY(-4px);
        background: rgba(255, 255, 255, 0.12);
        box-shadow: 0 12px 24px rgba(0, 0, 0, 0.2);
    }

    .notification-btn i {
        background: linear-gradient(135deg, #dc3545, #c82333);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
    }

    .notification-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
        font-size: 0.65rem;
        font-weight: 600;
        padding: 2px 6px;
        border-radius: 50%;
        min-width: 18px;
        height: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Boutons standards pour les actions */
    .btn-primary-glass {
        background: linear-gradient(135deg, #667eea, #764ba2);
        border: 1px solid rgba(255, 255, 255, 0.1);
        color: white;
        padding: 0.625rem 1.25rem;
        border-radius: 12px;
        font-weight: 500;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }

    .btn-primary-glass:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(102, 126, 234, 0.4);
        background: linear-gradient(135deg, #7c8ff0, #8759b3);
    }

    .btn-glass {
        background: rgba(255, 255, 255, 0.08);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.1);
        color: rgba(255, 255, 255, 0.9);
        padding: 0.625rem 1.25rem;
        border-radius: 12px;
        font-weight: 500;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }

    .btn-glass:hover {
        background: rgba(255, 255, 255, 0.15);
        transform: translateY(-2px);
        color: white;
    }

    @media (max-width: 768px) {
        .module-header {
            padding: 1.25rem 1rem;
        }

        .module-header-content {
            flex-direction: column;
            align-items: flex-start;
            gap: 1rem;
        }

        .module-header-title {
            font-size: 1.5rem;
        }

        .module-header-actions {
            width: 100%;
            justify-content: flex-start;
        }
    }
</style>

<div class="module-header">
    <div class="module-header-content">
        <div class="module-header-left">
            <div class="module-header-icon">
                <i class="bi <?php echo $moduleIcon ?? 'bi-grid'; ?>"></i>
            </div>
            <h1 class="module-header-title"><?php echo $moduleTitle ?? 'Module'; ?></h1>
        </div>
        <div class="module-header-actions">
            <button class="notification-btn" onclick="toggleNotifications()">
                <i class="bi bi-bell"></i>
                <span class="notification-badge">3</span>
            </button>
            <?php if (!empty($moduleActions)): ?>
            <?php echo $moduleActions; ?>
            <?php endif; ?>
        </div>
    </div>
</div>