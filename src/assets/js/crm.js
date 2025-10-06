/**
 * JavaScript révolutionnaire pour le module CRM Helios
 * Fonctionnalités avancées avec Alpine.js et IA
 */

// =====================================================
// CONFIGURATION GLOBALE
// =====================================================

const CRM_CONFIG = {
    api: {
        base_url: '/api/crm',
        timeout: 30000
    },
    kanban: {
        animation_speed: 150,
        auto_refresh: true,
        refresh_interval: 30000
    },
    ai: {
        prediction_threshold: 0.7,
        suggestion_refresh: 60000
    },
    ui: {
        notification_duration: 5000,
        loading_delay: 300
    }
};

// =====================================================
// UTILITAIRES GLOBAUX
// =====================================================

class CrmUtils {
    /**
     * Formatter une devise
     */
    static formatCurrency(amount, currency = 'EUR', locale = 'fr-FR') {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: currency,
            minimumFractionDigits: 0,
            maximumFractionDigits: 0
        }).format(amount || 0);
    }

    /**
     * Formatter une date relative
     */
    static formatRelativeDate(date) {
        const now = new Date();
        const target = new Date(date);
        const diffTime = now - target;
        const diffDays = Math.floor(diffTime / (1000 * 60 * 60 * 24));

        if (diffDays === 0) return "Aujourd'hui";
        if (diffDays === 1) return "Hier";
        if (diffDays < 7) return `Il y a ${diffDays} jours`;
        if (diffDays < 30) return `Il y a ${Math.floor(diffDays / 7)} semaines`;
        if (diffDays < 365) return `Il y a ${Math.floor(diffDays / 30)} mois`;
        return `Il y a ${Math.floor(diffDays / 365)} ans`;
    }

    /**
     * Calculer la couleur selon le score
     */
    static getScoreColor(score) {
        if (score >= 80) return '#4CAF50';
        if (score >= 60) return '#2196F3';
        if (score >= 40) return '#FF9800';
        return '#F44336';
    }

    /**
     * Générer un ID unique
     */
    static generateId() {
        return Date.now().toString(36) + Math.random().toString(36).substr(2);
    }

    /**
     * Debounce une fonction
     */
    static debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    /**
     * API helper avec gestion d'erreurs
     */
    static async apiCall(endpoint, options = {}) {
        try {
            const response = await fetch(CRM_CONFIG.api.base_url + endpoint, {
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...options.headers
                },
                ...options
            });

            if (!response.ok) {
                throw new Error(`API Error: ${response.status}`);
            }

            return await response.json();
        } catch (error) {

            throw error;
        }
    }
}

// =====================================================
// SYSTÈME DE NOTIFICATIONS
// =====================================================

class NotificationSystem {
    constructor() {
        this.container = this.createContainer();
        this.notifications = [];
    }

    createContainer() {
        const container = document.createElement('div');
        container.id = 'notification-container';
        container.className = 'fixed top-4 right-4 z-50 space-y-2';
        document.body.appendChild(container);
        return container;
    }

    show(message, type = 'info', duration = CRM_CONFIG.ui.notification_duration) {
        const notification = this.createNotification(message, type);
        this.container.appendChild(notification);
        this.notifications.push(notification);

        // Animation d'entrée
        setTimeout(() => notification.classList.add('translate-x-0', 'opacity-100'), 50);

        // Auto-remove
        if (duration > 0) {
            setTimeout(() => this.remove(notification), duration);
        }

        return notification;
    }

    createNotification(message, type) {
        const notification = document.createElement('div');
        notification.className = `
            transform translate-x-full opacity-0 transition-all duration-300
            max-w-sm bg-white rounded-lg shadow-lg border-l-4 p-4
            ${this.getTypeClasses(type)}
        `;

        const icon = this.getTypeIcon(type);
        notification.innerHTML = `
            <div class="flex items-start">
                <div class="flex-shrink-0">
                    <i class="fas ${icon} text-lg"></i>
                </div>
                <div class="ml-3 flex-1">
                    <p class="text-sm font-medium text-gray-900">${message}</p>
                </div>
                <div class="ml-4 flex-shrink-0">
                    <button class="close-btn text-gray-400 hover:text-gray-600 transition-colors">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
        `;

        notification.querySelector('.close-btn').onclick = () => this.remove(notification);

        return notification;
    }

    getTypeClasses(type) {
        const classes = {
            success: 'border-green-400 text-green-700',
            error: 'border-red-400 text-red-700',
            warning: 'border-yellow-400 text-yellow-700',
            info: 'border-blue-400 text-blue-700'
        };
        return classes[type] || classes.info;
    }

    getTypeIcon(type) {
        const icons = {
            success: 'fa-check-circle',
            error: 'fa-exclamation-circle',
            warning: 'fa-exclamation-triangle',
            info: 'fa-info-circle'
        };
        return icons[type] || icons.info;
    }

    remove(notification) {
        notification.classList.add('translate-x-full', 'opacity-0');
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
            this.notifications = this.notifications.filter(n => n !== notification);
        }, 300);
    }
}

// Instance globale des notifications
window.crmNotifications = new NotificationSystem();

// =====================================================
// GESTION DU KANBAN BOARD
// =====================================================

class KanbanBoard {
    constructor(element) {
        this.element = element;
        this.columns = new Map();
        this.draggedCard = null;
        this.init();
    }

    init() {
        this.setupSortable();
        this.setupEventListeners();
    }

    setupSortable() {
        const columns = this.element.querySelectorAll('.kanban-column .kanban-body');

        columns.forEach(column => {
            new Sortable(column, {
                group: 'opportunities',
                animation: CRM_CONFIG.kanban.animation_speed,
                ghostClass: 'opacity-50',
                chosenClass: 'transform rotate-2 scale-105',
                dragClass: 'shadow-2xl',
                onStart: (evt) => {
                    this.draggedCard = evt.item;
                    evt.item.classList.add('dragging');
                },
                onEnd: (evt) => {
                    evt.item.classList.remove('dragging');
                    this.handleCardMove(evt);
                }
            });
        });
    }

    setupEventListeners() {
        // Auto-refresh si activé
        if (CRM_CONFIG.kanban.auto_refresh) {
            setInterval(() => {
                this.refreshData();
            }, CRM_CONFIG.kanban.refresh_interval);
        }
    }

    async handleCardMove(evt) {
        const cardId = evt.item.dataset.id;
        const newStage = evt.to.closest('.kanban-column').dataset.stage;
        const oldStage = evt.from.closest('.kanban-column').dataset.stage;

        if (newStage === oldStage) return;

        try {
            // Optimistic UI update
            this.updateCardVisually(evt.item, newStage);

            const result = await CrmUtils.apiCall('/opportunities/move-stage', {
                method: 'POST',
                body: JSON.stringify({
                    opportunity_id: cardId,
                    new_stage: newStage
                })
            });

            if (result.success) {
                crmNotifications.show(result.message, 'success');
                this.triggerStageAnimation(evt.item, newStage);

                // Mettre à jour les métriques
                this.updateMetrics();
            } else {
                throw new Error(result.error);
            }

        } catch (error) {
            // Rollback en cas d'erreur
            evt.from.appendChild(evt.item);
            crmNotifications.show('Erreur lors du déplacement: ' + error.message, 'error');
        }
    }

    updateCardVisually(card, newStage) {
        // Mettre à jour l'apparence de la carte selon le nouveau stage
        card.className = card.className.replace(/stage-\w+/g, `stage-${newStage}`);

        // Mettre à jour la probabilité si nécessaire
        const probabilityBar = card.querySelector('.probability-fill');
        const probabilityText = card.querySelector('.probability-text');

        const stageProbabilities = {
            prospect: 10,
            qualified: 25,
            proposal: 50,
            negotiation: 75,
            won: 100,
            lost: 0
        };

        if (probabilityBar && probabilityText) {
            const newProbability = stageProbabilities[newStage] || 25;
            probabilityBar.style.width = newProbability + '%';
            probabilityText.textContent = newProbability + '%';
        }
    }

    triggerStageAnimation(card, newStage) {
        // Animations spécifiques selon le stage
        if (newStage === 'won') {
            this.celebrateWin(card);
        } else if (newStage === 'lost') {
            this.animateLoss(card);
        }
    }

    celebrateWin(card) {
        // Animation de célébration pour une vente gagnée
        card.style.background = 'linear-gradient(135deg, #4CAF50, #8BC34A)';
        card.style.color = 'white';

        // Confetti effect (simplifié)
        const confetti = document.createElement('div');
        confetti.innerHTML = '🎉';
        confetti.style.cssText = `
            position: absolute;
            font-size: 2rem;
            animation: confetti 2s ease-out;
            pointer-events: none;
        `;
        card.appendChild(confetti);

        setTimeout(() => confetti.remove(), 2000);
    }

    animateLoss(card) {
        // Animation discrète pour une perte
        card.style.background = 'linear-gradient(135deg, #f5f5f5, #eeeeee)';
        card.style.opacity = '0.7';
    }

    async refreshData() {
        try {
            const data = await CrmUtils.apiCall('/pipeline/realtime-update');

            if (data.updates && data.updates.length > 0) {
                this.applyUpdates(data.updates);
            }

        } catch (error) {

        }
    }

    applyUpdates(updates) {
        updates.forEach(update => {
            switch (update.type) {
                case 'opportunity_moved':
                    this.updateOpportunityPosition(update);
                    break;
                case 'opportunity_created':
                    this.addNewOpportunity(update);
                    break;
                case 'opportunity_updated':
                    this.updateOpportunity(update);
                    break;
            }
        });
    }

    updateMetrics() {
        // Recalculer et mettre à jour les métriques affichées
        const columns = this.element.querySelectorAll('.kanban-column');

        columns.forEach(column => {
            const cards = column.querySelectorAll('.opportunity-card');
            const totalValue = Array.from(cards).reduce((sum, card) => {
                const amount = parseInt(card.dataset.amount) || 0;
                return sum + amount;
            }, 0);

            const valueDisplay = column.querySelector('.kanban-value');
            if (valueDisplay) {
                valueDisplay.textContent = CrmUtils.formatCurrency(totalValue);
            }
        });
    }
}

// =====================================================
// COMPOSANTS ALPINE.JS
// =====================================================

// Composant principal du Kanban
window.pipelineKanban = () => ({
    // État de base
    viewMode: 'kanban',
    autoRefresh: true,
    lastUpdate: new Date().toLocaleTimeString(),

    // Données
    kanbanData: window.initialKanbanData || {},
    pipelineStats: window.initialPipelineStats || {},
    alerts: window.initialAlerts || [],

    // Filtres
    filters: {
        assigned_to: '',
        search: '',
        date_from: '',
        date_to: ''
    },

    // Modals
    showNewOpportunity: false,
    showAiModal: false,
    showFiltersModal: false,

    // Formulaires
    newOpportunity: {
        client_id: '',
        nom: '',
        description: '',
        montant: '',
        stage: 'prospect'
    },

    // IA
    aiSuggestions: [],
    currentOpportunity: null,

    // UI
    loading: false,

    init() {
        this.initKanban();
        this.setupAutoRefresh();
        this.loadSavedFilters();
    },

    initKanban() {
        this.$nextTick(() => {
            const kanbanElement = this.$refs.kanbanBoard;
            if (kanbanElement) {
                this.kanbanBoard = new KanbanBoard(kanbanElement);
            }
        });
    },

    setupAutoRefresh() {
        if (this.autoRefresh) {
            setInterval(() => {
                this.refreshData();
            }, CRM_CONFIG.kanban.refresh_interval);
        }
    },

    loadSavedFilters() {
        const saved = localStorage.getItem('crm_kanban_filters');
        if (saved) {
            this.filters = { ...this.filters, ...JSON.parse(saved) };
        }
    },

    saveFilters() {
        localStorage.setItem('crm_kanban_filters', JSON.stringify(this.filters));
    },

    async refreshData() {
        try {
            this.lastUpdate = new Date().toLocaleTimeString();

            const response = await CrmUtils.apiCall('/pipeline/realtime-update', {
                method: 'GET'
            });

            if (response.updates) {
                // Traiter les mises à jour
                this.processUpdates(response.updates);
            }

        } catch (error) {

        }
    },

    processUpdates(updates) {
        // Traitement des mises à jour temps réel
        updates.forEach(update => {
            switch (update.type) {
                case 'opportunity_moved':
                    this.handleOpportunityMoved(update);
                    break;
                case 'new_opportunity':
                    this.handleNewOpportunity(update);
                    break;
                case 'metrics_updated':
                    this.pipelineStats = update.data;
                    break;
            }
        });
    },

    async applyFilters() {
        this.loading = true;
        this.saveFilters();

        try {
            const params = new URLSearchParams(this.filters);
            const response = await fetch(`/crm/pipeline/kanban?${params}`);

            if (response.ok) {
                // Recharger la page avec les nouveaux filtres
                window.location.search = params.toString();
            }

        } catch (error) {
            crmNotifications.show('Erreur lors de l\'application des filtres', 'error');
        } finally {
            this.loading = false;
        }
    },

    clearFilters() {
        this.filters = {
            assigned_to: '',
            search: '',
            date_from: '',
            date_to: ''
        };
        this.applyFilters();
    },

    // Actions rapides sur les opportunités
    async quickCall(opportunity) {
        try {
            // Enregistrer l'activité
            await CrmUtils.apiCall('/activities/create', {
                method: 'POST',
                body: JSON.stringify({
                    client_id: opportunity.client_id,
                    opportunity_id: opportunity.id,
                    type: 'call',
                    description: `Appel rapide - ${opportunity.nom}`,
                    date_activite: new Date().toISOString()
                })
            });

            // Ouvrir l'application téléphone si possible
            if (opportunity.client_telephone) {
                window.open(`tel:${opportunity.client_telephone}`);
            }

            crmNotifications.show('Appel enregistré', 'success');

        } catch (error) {
            crmNotifications.show('Erreur lors de l\'enregistrement', 'error');
        }
    },

    async quickEmail(opportunity) {
        const subject = encodeURIComponent(`Suivi - ${opportunity.nom}`);
        const body = encodeURIComponent(`Bonjour,\n\nJe vous contacte concernant votre projet "${opportunity.nom}".\n\nCordialement`);

        window.open(`mailto:${opportunity.client_email}?subject=${subject}&body=${body}`);

        // Enregistrer l'activité
        this.logActivity(opportunity, 'email', 'Email envoyé');
    },

    async quickMeeting(opportunity) {
        // Ouvrir le modal de planification de réunion
        this.currentOpportunity = opportunity;
        this.showMeetingModal = true;
    },

    async logActivity(opportunity, type, description) {
        try {
            await CrmUtils.apiCall('/activities/create', {
                method: 'POST',
                body: JSON.stringify({
                    client_id: opportunity.client_id,
                    opportunity_id: opportunity.id,
                    type: type,
                    description: description,
                    date_activite: new Date().toISOString()
                })
            });
        } catch (error) {

        }
    },

    // Gestion des suggestions IA
    async showAiSuggestions(opportunity) {
        this.currentOpportunity = opportunity;
        this.loading = true;

        try {
            const response = await CrmUtils.apiCall(`/opportunities/${opportunity.id}/ai-suggestions`);
            this.aiSuggestions = response.suggestions;
            this.showAiModal = true;

        } catch (error) {
            crmNotifications.show('Erreur lors du chargement des suggestions', 'error');
        } finally {
            this.loading = false;
        }
    },

    async applySuggestion(suggestion) {
        try {
            await CrmUtils.apiCall('/ai/execute-action', {
                method: 'POST',
                body: JSON.stringify({
                    action: suggestion.type,
                    opportunity_id: this.currentOpportunity.id,
                    data: suggestion
                })
            });

            crmNotifications.show(`Action appliquée: ${suggestion.title}`, 'success');
            this.showAiModal = false;

        } catch (error) {
            crmNotifications.show('Erreur lors de l\'application', 'error');
        }
    },

    // Création d'opportunité
    async createOpportunity() {
        if (!this.validateOpportunityForm()) return;

        this.loading = true;

        try {
            const response = await CrmUtils.apiCall('/opportunities/create', {
                method: 'POST',
                body: JSON.stringify(this.newOpportunity)
            });

            if (response.success) {
                crmNotifications.show('Opportunité créée avec succès', 'success');
                this.showNewOpportunity = false;
                this.resetOpportunityForm();
                await this.refreshData();

            } else {
                throw new Error(response.error);
            }

        } catch (error) {
            crmNotifications.show('Erreur: ' + error.message, 'error');
        } finally {
            this.loading = false;
        }
    },

    validateOpportunityForm() {
        const required = ['client_id', 'nom', 'montant'];

        for (let field of required) {
            if (!this.newOpportunity[field]) {
                crmNotifications.show(`Le champ ${field} est obligatoire`, 'warning');
                return false;
            }
        }

        if (this.newOpportunity.montant <= 0) {
            crmNotifications.show('Le montant doit être supérieur à 0', 'warning');
            return false;
        }

        return true;
    },

    resetOpportunityForm() {
        this.newOpportunity = {
            client_id: '',
            nom: '',
            description: '',
            montant: '',
            stage: 'prospect'
        };
    },

    // Navigation
    viewOpportunity(id) {
        window.location.href = `/crm/opportunities/${id}`;
    },

    // Gestion des alertes
    dismissAlert(alertId) {
        this.alerts = this.alerts.filter(alert => alert.id !== alertId);
    },

    // Utilitaires
    formatCurrency(amount) {
        return CrmUtils.formatCurrency(amount);
    },

    getUrgencyClass(urgency) {
        const classes = {
            overdue: 'border-red-500 bg-red-50',
            urgent: 'border-yellow-500 bg-yellow-50',
            normal: 'border-green-500 bg-white'
        };
        return classes[urgency] || classes.normal;
    },

    getScoreColor(score) {
        return CrmUtils.getScoreColor(score);
    }
});

// =====================================================
// COMPOSANT DÉTAIL CLIENT
// =====================================================

window.clientDetail = () => ({
    client: window.clientData || {},
    timeline: window.timelineData || [],
    metrics: window.metricsData || {},

    // Modals
    showNewActivityModal: false,
    showNewOpportunityModal: false,
    showEditModal: false,

    // Formulaires
    newActivity: {
        type: '',
        description: '',
        resultat: ''
    },

    init() {
        this.initCharts();
    },

    initCharts() {
        this.$nextTick(() => {
            this.initPerformanceChart();
        });
    },

    initPerformanceChart() {
        const ctx = document.getElementById('performanceChart');
        if (!ctx) return;

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun'],
                datasets: [{
                    label: 'Chiffre d\'affaires',
                    data: [12000, 19000, 15000, 25000, 22000, 30000],
                    borderColor: '#2E86AB',
                    backgroundColor: 'rgba(46, 134, 171, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return CrmUtils.formatCurrency(value);
                            }
                        }
                    }
                }
            }
        });
    },

    // Gestion des métriques
    healthScoreClass(score) {
        if (score >= 80) return 'health-score-excellent';
        if (score >= 60) return 'health-score-good';
        if (score >= 40) return 'health-score-warning';
        return 'health-score-danger';
    },

    statusClass(status) {
        const classes = {
            client: 'bg-green-100 text-green-800',
            prospect: 'bg-blue-100 text-blue-800',
            lead: 'bg-yellow-100 text-yellow-800'
        };
        return classes[status] || 'bg-gray-100 text-gray-800';
    },

    trendClass(trend) {
        const classes = {
            up: 'bg-green-100 text-green-800',
            down: 'bg-red-100 text-red-800',
            stable: 'bg-gray-100 text-gray-800'
        };
        return classes[trend] || classes.stable;
    },

    trendIcon(trend) {
        const icons = {
            up: 'fa-arrow-up',
            down: 'fa-arrow-down',
            stable: 'fa-minus'
        };
        return icons[trend] || icons.stable;
    },

    // Actions
    async executeAction(type, action) {
        switch(type) {
            case 'follow_up':
                this.newActivity.type = 'call';
                this.newActivity.description = 'Appel de suivi recommandé par l\'IA';
                this.showNewActivityModal = true;
                break;

            case 'create_opportunity':
                this.showNewOpportunityModal = true;
                break;

            default:
                crmNotifications.show(`Action ${action.title} en cours de traitement`, 'info');
        }
    },

    async createActivity() {
        if (!this.newActivity.type || !this.newActivity.description) {
            crmNotifications.show('Veuillez remplir tous les champs obligatoires', 'warning');
            return;
        }

        try {
            const response = await CrmUtils.apiCall('/activities/create', {
                method: 'POST',
                body: JSON.stringify({
                    ...this.newActivity,
                    client_id: this.client.id
                })
            });

            if (response.success) {
                crmNotifications.show('Activité créée avec succès', 'success');
                this.showNewActivityModal = false;
                this.newActivity = { type: '', description: '', resultat: '' };

                // Recharger la timeline
                setTimeout(() => window.location.reload(), 1000);

            } else {
                throw new Error(response.error);
            }

        } catch (error) {
            crmNotifications.show('Erreur: ' + error.message, 'error');
        }
    },

    exportToPdf() {
        window.location.href = `/crm/clients/${this.client.id}/export/pdf`;
    },

    viewOpportunity(id) {
        window.location.href = `/crm/opportunities/${id}`;
    }
});

// =====================================================
// COMPOSANT FORMULAIRE OPPORTUNITÉ
// =====================================================

window.opportunityForm = () => ({
    aiEnabled: true,
    selectedClient: null,
    nameSuggestions: [],

    form: window.opportunityFormData || {
        client_id: '',
        nom: '',
        description: '',
        montant: 0,
        stage: 'prospect',
        probability: 25,
        date_close_prevue: '',
        source: 'manual',
        assigned_to: ''
    },

    aiPrediction: {
        probability: 25,
        predicted_date: '',
        recommendation: ''
    },

    aiFactors: [],
    suggestedActions: [],

    init() {
        if (this.form.client_id) {
            this.loadClientInfo();
        }
        this.updatePredictions();
    },

    async loadClientInfo() {
        // En production, ceci chargerait les vraies données client
        this.selectedClient = {
            nom: 'Client Example',
            email: 'client@example.com',
            score: 85,
            status: 'Prospect qualifié'
        };

        this.generateAiFactors();
    },

    generateAiFactors() {
        this.aiFactors = [
            { name: 'Score client élevé', impact: +15 },
            { name: 'Secteur favorable', impact: +10 },
            { name: 'Première opportunité', impact: +5 },
            { name: 'Montant important', impact: this.form.montant > 50000 ? -5 : +5 }
        ];
    },

    async onClientChange() {
        if (this.form.client_id) {
            await this.loadClientInfo();
            this.generateSuggestions();
            this.updatePredictions();
        }
    },

    generateSuggestions() {
        if (!this.selectedClient) return;

        this.nameSuggestions = [
            'Solution CRM Enterprise',
            'Migration système existant',
            'Formation équipe commerciale',
            'Intégration API custom',
            'Audit et optimisation'
        ];
    },

    updateProbability() {
        const stages = window.stageData || {};
        if (stages[this.form.stage]) {
            this.form.probability = stages[this.form.stage].probability;
            this.aiPrediction.probability = this.form.probability;
        }
        this.updatePredictions();
    },

    updatePredictions() {
        this.generateSuggestedActions();
        this.updateClosingDate();
        this.calculateDynamicProbability();
    },

    calculateDynamicProbability() {
        let probability = this.form.probability;

        // Ajustements basés on les données
        this.aiFactors.forEach(factor => {
            probability += factor.impact;
        });

        this.aiPrediction.probability = Math.max(5, Math.min(95, probability));
        this.generateAiRecommendation();
    },

    generateAiRecommendation() {
        const probability = this.aiPrediction.probability;

        if (probability > 75) {
            this.aiPrediction.recommendation = "Excellente opportunité ! Concentrez-vous sur la fermeture rapide.";
        } else if (probability > 50) {
            this.aiPrediction.recommendation = "Opportunité prometteuse. Identifiez les derniers obstacles.";
        } else if (probability > 25) {
            this.aiPrediction.recommendation = "Besoin de qualification supplémentaire. Creusez les besoins.";
        } else {
            this.aiPrediction.recommendation = "Probabilité faible. Requalifiez ou re-priorisez.";
        }
    },

    generateSuggestedActions() {
        this.suggestedActions = [];

        if (this.form.stage === 'prospect') {
            this.suggestedActions.push({
                id: 1,
                title: 'Appel de qualification',
                description: 'Planifier un appel pour qualifier les besoins',
                priority: 'high',
                selected: true
            });
        }

        if (this.form.stage === 'qualified') {
            this.suggestedActions.push({
                id: 2,
                title: 'Démonstration produit',
                description: 'Organiser une démo personnalisée',
                priority: 'high',
                selected: true
            });
        }

        if (this.form.montant > 50000) {
            this.suggestedActions.push({
                id: 3,
                title: 'Rencontre décideur',
                description: 'Organiser une réunion avec le décideur final',
                priority: 'medium',
                selected: false
            });
        }
    },

    updateClosingDate() {
        const baseDays = {
            prospect: 60,
            qualified: 45,
            proposal: 30,
            negotiation: 15
        }[this.form.stage] || 30;

        const adjustmentDays = this.form.montant > 100000 ? 30 :
                              this.form.montant > 50000 ? 15 : 0;

        const totalDays = baseDays + adjustmentDays;
        const predictedDate = new Date();
        predictedDate.setDate(predictedDate.getDate() + totalDays);

        this.aiPrediction.predicted_date = predictedDate.toISOString().split('T')[0];
        this.form.date_close_prevue = this.aiPrediction.predicted_date;
    },

    getDealSizeClass() {
        if (this.form.montant > 100000) return 'text-red-600 font-medium';
        if (this.form.montant > 50000) return 'text-yellow-600 font-medium';
        if (this.form.montant > 10000) return 'text-green-600 font-medium';
        return 'text-gray-600';
    },

    getDealSizeLabel() {
        if (this.form.montant > 100000) return 'Deal Enterprise (>100k€)';
        if (this.form.montant > 50000) return 'Deal Important (>50k€)';
        if (this.form.montant > 10000) return 'Deal Standard (>10k€)';
        return 'Petit deal (<10k€)';
    },

    isFormValid() {
        return this.form.client_id &&
               this.form.nom.trim() &&
               this.form.montant > 0;
    },

    async saveDraft() {
        try {
            await CrmUtils.apiCall('/opportunities/draft', {
                method: 'POST',
                body: JSON.stringify(this.form)
            });

            crmNotifications.show('Brouillon sauvegardé', 'success');
        } catch (error) {
            crmNotifications.show('Erreur sauvegarde: ' + error.message, 'error');
        }
    },

    async submitForm() {
        if (!this.isFormValid()) {
            crmNotifications.show('Veuillez remplir tous les champs obligatoires', 'warning');
            return;
        }

        try {
            const url = window.formAction || '/crm/opportunities/create';

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    ...this.form,
                    suggested_actions: this.suggestedActions.filter(a => a.selected),
                    ai_predictions: this.aiPrediction
                })
            });

            const result = await response.json();

            if (result.success) {
                crmNotifications.show('Opportunité sauvegardée avec succès', 'success');

                setTimeout(() => {
                    window.location.href = result.redirect || '/crm/pipeline';
                }, 1000);

            } else {
                throw new Error(result.error);
            }

        } catch (error) {
            crmNotifications.show('Erreur: ' + error.message, 'error');
        }
    }
});

// =====================================================
// INITIALISATION GLOBALE
// =====================================================

document.addEventListener('DOMContentLoaded', function() {
    // Ajouter les styles CSS pour les animations manquantes
    const style = document.createElement('style');
    style.textContent = `
        @keyframes confetti {
            0% { transform: translateY(0) rotate(0deg); opacity: 1; }
            100% { transform: translateY(-100px) rotate(360deg); opacity: 0; }
        }
        .dragging {
            opacity: 0.8;
            transform: rotate(5deg) scale(1.02);
            z-index: 1000;
        }
    `;
    document.head.appendChild(style);

    // Initialiser les tooltips et autres composants UI si nécessaire

});

// Export pour utilisation dans d'autres modules
window.CrmUtils = CrmUtils;
window.CRM_CONFIG = CRM_CONFIG;