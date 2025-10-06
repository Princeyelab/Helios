// Dashboard JavaScript - Version débogage
console.log('🚀 dashboard.js loaded');

// Vérifier que le DOM est prêt
if (document.readyState === 'loading') {
    console.log('⏳ Waiting for DOM...');
    document.addEventListener('DOMContentLoaded', initDashboard);
} else {
    console.log('✅ DOM already ready');
    initDashboard();
}

function initDashboard() {
    console.log('🎯 initDashboard called');
    console.log('Current URL:', window.location.href);
    console.log('Session storage:', sessionStorage);

    // Initialiser les compteurs
    initCounters();

    // Charger les données du dashboard
    loadDashboardData();

    // Updates en temps réel
    initRealTimeUpdates();
}

async function loadDashboardData() {
    console.log('📊 loadDashboardData() started');

    try {
        const url = '/api/v1/dashboard?action=getKPIs';
        console.log('🔄 Fetching:', url);

        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin', // Important pour les cookies de session
            headers: {
                'Accept': 'application/json',
            }
        });

        console.log('📨 Response:', {
            status: response.status,
            statusText: response.statusText,
            headers: response.headers,
            url: response.url
        });

        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }

        const text = await response.text();
        console.log('📝 Raw response:', text);

        let data;
        try {
            data = JSON.parse(text);
        } catch (e) {
            console.error('JSON parse error:', e);
            throw new Error('Invalid JSON response');
        }

        console.log('📦 Parsed data:', data);

        if (data.error) {
            console.error('API Error:', data.error);
            showError('Erreur API: ' + data.error);
            return;
        }

        if (data.kpis) {
            console.log('✅ Updating dashboard with KPIs:', data.kpis);
            updateMainStats(data.kpis);

            if (data.graphiques) {
                initCharts(data.graphiques);
            }
        }

        // Charger les autres données
        console.log('📈 Loading additional data...');
        loadTopRentables();
        loadMoinsRentables();
        loadInterContrats(); // Ajout des inter-contrats
        loadSoldeConges();
        loadAnciennete();
        loadClientsData();

    } catch (error) {
        console.error('❌ Error in loadDashboardData:', error);
        console.error('Stack:', error.stack);
        showError('Erreur de chargement: ' + error.message);
    }
}

function updateMainStats(kpis) {
    console.log('📊 Updating main stats:', kpis);

    // CA Mensuel
    const caElement = document.getElementById('ca-mensuel');
    if (caElement) {
        caElement.textContent = (kpis.ca_mensuel || 0).toLocaleString('fr-FR') + ' €';
    } else {
        console.warn('Element #ca-mensuel not found');
    }

    // Evolution CA
    const evoElement = document.getElementById('ca-evolution');
    const evoIcon = document.getElementById('ca-evolution-icon');
    if (evoElement && evoIcon) {
        const evolution = kpis.evolution_ca || 0;
        evoElement.textContent = (evolution > 0 ? '+' : '') + evolution + '%';
        evoIcon.className = evolution > 0 ? 'bi bi-arrow-up-short text-success' : 'bi bi-arrow-down-short text-danger';
    }

    // Consultants actifs
    const consultantsElement = document.getElementById('consultants-actifs');
    if (consultantsElement) {
        consultantsElement.textContent = kpis.consultants_actifs || 0;
    }

    // TJM Moyen
    const tjmElement = document.getElementById('tjm-moyen');
    if (tjmElement) {
        tjmElement.textContent = kpis.tjm_moyen || 0;
    }

    // Taux occupation
    const tauxElement = document.getElementById('taux-occupation');
    if (tauxElement) {
        tauxElement.textContent = (kpis.taux_occupation || 0) + '%';
    }
}

async function loadTopRentables() {
    console.log('💰 Loading top rentables...');
    const tableBody = document.getElementById('topRentablesTable');
    if (!tableBody) {
        console.warn('Element #topRentablesTable not found');
        return;
    }

    try {
        const response = await fetch('/api/v1/dashboard?action=topRentables', {
            credentials: 'same-origin'
        });
        const data = await response.json();

        console.log('Top rentables data:', data);

        if (data.success && data.data && data.data.length > 0) {
            tableBody.innerHTML = data.data.map((item, index) => `
                <tr>
                    <td>${index + 1}</td>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="avatar-sm bg-primary text-white rounded-circle me-3 d-flex align-items-center justify-content-center">
                                ${item.prenom ? item.prenom[0] : ''}${item.nom ? item.nom[0] : ''}
                            </div>
                            <div>
                                <div class="fw-medium">${item.prenom || ''} ${item.nom || ''}</div>
                                <small class="text-muted">${item.poste || 'Consultant'}</small>
                            </div>
                        </div>
                    </td>
                    <td>${item.client || 'Non affecté'}</td>
                    <td class="text-end fw-bold">${item.tjm || 0}€</td>
                    <td class="text-end">
                        <span class="badge bg-success">${item.marge_brute || 0}€</span>
                    </td>
                </tr>
            `).join('');
        } else {
            tableBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">Aucune donnée disponible</td></tr>';
        }
    } catch (error) {
        console.error('Error loading top rentables:', error);
        tableBody.innerHTML = '<tr><td colspan="5" class="text-center text-danger">Erreur de chargement</td></tr>';
    }
}

// Autres fonctions similaires...
async function loadInterContrats() {
    console.log('⚠️ Loading inter-contrats...');
    const tableBody = document.getElementById('interContratsTable');
    if (!tableBody) {
        console.warn('Element #interContratsTable not found');
        return;
    }

    try {
        const response = await fetch('/api/v1/dashboard?action=interContrats', {
            credentials: 'same-origin'
        });
        const data = await response.json();

        console.log('Inter-contrats data:', data);

        if (data.success && data.data && data.data.length > 0) {
            tableBody.innerHTML = data.data.map((item, index) => `
                <tr class="${item.perte_mensuelle > 3000 ? 'table-danger' : ''}">
                    <td>${index + 1}</td>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="avatar-sm bg-danger text-white rounded-circle me-3 d-flex align-items-center justify-content-center">
                                ${item.prenom ? item.prenom[0] : ''}${item.nom ? item.nom[0] : ''}
                            </div>
                            <div>
                                <div class="fw-medium">${item.prenom || ''} ${item.nom || ''}</div>
                                <small class="text-muted">${item.poste || 'Consultant'}</small>
                            </div>
                        </div>
                    </td>
                    <td>${item.poste || 'Consultant'}</td>
                    <td>
                        <span class="badge bg-warning">${item.jours_intercontrat || 0} jours</span>
                    </td>
                    <td>${item.salaire ? item.salaire.toLocaleString('fr-FR') + '€' : 'N/A'}</td>
                    <td>${item.cout_total ? item.cout_total.toLocaleString('fr-FR') + '€' : 'N/A'}</td>
                    <td class="text-end">
                        <span class="badge bg-danger fs-6">-${item.perte_mensuelle ? item.perte_mensuelle.toLocaleString('fr-FR') : '0'}€</span>
                    </td>
                </tr>
            `).join('');
        } else {
            tableBody.innerHTML = '<tr><td colspan="7" class="text-center text-success py-4">✅ Aucun consultant en inter-contrat actuellement</td></tr>';
        }
    } catch (error) {
        console.error('Error loading inter-contrats:', error);
        tableBody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">Erreur de chargement</td></tr>';
    }
}

async function loadMoinsRentables() {
    console.log('📉 Loading moins rentables...');
    const tableBody = document.getElementById('moinsRentablesTable');
    if (!tableBody) {
        console.warn('Element #moinsRentablesTable not found');
        return;
    }

    try {
        const response = await fetch('/api/v1/dashboard?action=moinsRentables', {
            credentials: 'same-origin'
        });
        const data = await response.json();

        console.log('Moins rentables data:', data);

        if (data.success && data.data && data.data.length > 0) {
            tableBody.innerHTML = data.data.map((item, index) => `
                <tr>
                    <td>${index + 1}</td>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="avatar-sm bg-warning text-white rounded-circle me-3 d-flex align-items-center justify-content-center">
                                ${item.prenom ? item.prenom[0] : ''}${item.nom ? item.nom[0] : ''}
                            </div>
                            <div>
                                <div class="fw-medium">${item.prenom || ''} ${item.nom || ''}</div>
                                <small class="text-muted">${item.poste || 'Consultant'}</small>
                            </div>
                        </div>
                    </td>
                    <td>${item.client || 'Non affecté'}</td>
                    <td class="text-end">${item.tjm || 0}€</td>
                    <td class="text-end">
                        <span class="badge bg-warning">${item.marge_brute || 0}€</span>
                    </td>
                </tr>
            `).join('');
        } else {
            tableBody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">Aucune donnée disponible</td></tr>';
        }
    } catch (error) {
        console.error('Error loading moins rentables:', error);
        tableBody.innerHTML = '<tr><td colspan="5" class="text-center text-danger">Erreur de chargement</td></tr>';
    }
}

async function loadSoldeConges() {
    console.log('🏖️ Loading solde congés...');
    const tableBody = document.getElementById('soldeCongesTable');
    if (!tableBody) {
        console.warn('Element #soldeCongesTable not found - skipping');
        return;
    }

    try {
        const response = await fetch('/api/v1/dashboard?action=soldeConges', {
            credentials: 'same-origin'
        });
        const data = await response.json();
        console.log('Solde congés data:', data);
        // Implementation si la table existe
    } catch (error) {
        console.error('Error loading solde congés:', error);
    }
}

async function loadAnciennete() {
    console.log('📅 Loading ancienneté...');
    const tableBody = document.getElementById('ancienneteTable');
    if (!tableBody) {
        console.warn('Element #ancienneteTable not found - skipping');
        return;
    }

    try {
        const response = await fetch('/api/v1/dashboard?action=anciennete', {
            credentials: 'same-origin'
        });
        const data = await response.json();
        console.log('Ancienneté data:', data);
        // Implementation si la table existe
    } catch (error) {
        console.error('Error loading ancienneté:', error);
    }
}

async function loadClientsData() {
    console.log('🏢 Loading clients data...');
    const container = document.getElementById('clientsTableContainer');
    if (!container) {
        console.warn('Element #clientsTableContainer not found - skipping');
        return;
    }
    // Implementation si le conteneur existe
}

function initCounters() {
    console.log('🔢 Initializing counters...');
    document.querySelectorAll('[data-counter]').forEach(element => {
        const target = parseInt(element.getAttribute('data-counter'));
        const duration = 2000;
        const increment = target / (duration / 16);
        let current = 0;
        const timer = setInterval(() => {
            current += increment;
            if (current >= target) {
                element.textContent = target.toLocaleString();
                clearInterval(timer);
            } else {
                element.textContent = Math.floor(current).toLocaleString();
            }
        }, 16);
    });
}

// Variables globales pour stocker les instances de charts
let caEvolutionChartInstance = null;
let tjmRepartitionChartInstance = null;

function initCharts(data) {
    console.log('📈 Initializing charts with:', data);

    // Détruire les charts existants avant d'en créer de nouveaux
    if (caEvolutionChartInstance) {
        caEvolutionChartInstance.destroy();
        caEvolutionChartInstance = null;
    }
    if (tjmRepartitionChartInstance) {
        tjmRepartitionChartInstance.destroy();
        tjmRepartitionChartInstance = null;
    }

    // Graphique évolution CA
    const caCtx = document.getElementById('caEvolutionChart');
    if (caCtx && data.ca_evolution && data.ca_evolution.length > 0) {
        caEvolutionChartInstance = new Chart(caCtx, {
            type: 'line',
            data: {
                labels: data.ca_evolution.map(d => d.mois),
                datasets: [{
                    label: 'CA Mensuel',
                    data: data.ca_evolution.map(d => d.ca_mensuel),
                    borderColor: 'rgb(103, 126, 234)',
                    backgroundColor: 'rgba(103, 126, 234, 0.1)',
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }

    // Graphique répartition TJM
    const tjmCtx = document.getElementById('tjmRepartitionChart');
    if (tjmCtx && data.repartition_tjm && data.repartition_tjm.length > 0) {
        tjmRepartitionChartInstance = new Chart(tjmCtx, {
            type: 'doughnut',
            data: {
                labels: data.repartition_tjm.map(d => d.tranche),
                datasets: [{
                    data: data.repartition_tjm.map(d => d.nombre),
                    backgroundColor: [
                        'rgba(103, 126, 234, 0.8)',
                        'rgba(240, 147, 251, 0.8)',
                        'rgba(79, 172, 254, 0.8)',
                        'rgba(250, 112, 154, 0.8)'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }
}

function initRealTimeUpdates() {
    console.log('🔄 Setting up real-time updates...');
    // Mise à jour toutes les 30 secondes
    setInterval(loadDashboardData, 30000);
}

function showError(message) {
    const debugOutput = document.getElementById('debug-output');
    if (debugOutput) {
        debugOutput.innerHTML += `<div class="text-danger">❌ ${message}</div>`;
    }
    console.error(message);
}

// Fonction de test global
window.testDashboard = function() {
    console.log('🧪 Manual test triggered');
    loadDashboardData();
};

console.log('✨ dashboard.js initialization complete');