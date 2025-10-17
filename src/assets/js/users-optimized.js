/**
 * Module Users Optimisé - Performance et mémoire
 * Implémente: Pagination, Event Delegation, Lazy Loading, Debouncing
 */

class UsersManager {
    constructor() {
        // Configuration
        this.config = {
            itemsPerPage: 50,
            debounceDelay: 300,
            maxCacheSize: 200
        };

        // État de l'application
        this.state = {
            currentPage: 1,
            totalPages: 1,
            totalUsers: 0,
            filters: {
                search: '',
                role: '',
                client: '',
                status: ''
            },
            sorting: {
                column: null,
                direction: null // 'asc' or 'desc'
            },
            cache: new Map(), // Cache LRU pour les utilisateurs
            loadingState: false
        };

        // Références DOM (initialisées une seule fois)
        this.dom = {};

        // Timers pour debouncing
        this.timers = {
            search: null,
            filter: null
        };

        // Pool de tooltips réutilisables
        this.tooltipPool = [];

        // Initialisation
        this.init();
    }

    init() {
        this.cacheDOM();
        this.bindEvents();
        this.loadUsers();
    }

    /**
     * Cache les références DOM pour éviter les re-queries
     */
    cacheDOM() {
        this.dom = {
            tableBody: document.getElementById('usersTableBody'),
            searchInput: document.getElementById('searchUser'),
            filterRole: document.getElementById('filterRole'),
            filterClient: document.getElementById('filterClient'),
            filterStatus: document.getElementById('filterStatus'),
            paginationContainer: document.getElementById('paginationContainer'),
            totalUsers: document.getElementById('totalUsers'),
            totalConsultants: document.getElementById('totalConsultants'),
            totalSalary: document.getElementById('totalSalary'),
            avgTJM: document.getElementById('avgTJM'),
            loadingIndicator: null
        };

        // Créer le conteneur de pagination s'il n'existe pas
        if (!this.dom.paginationContainer) {
            this.createPaginationContainer();
        }
    }

    /**
     * Event Delegation - Un seul listener par type d'événement
     */
    bindEvents() {
        // Event delegation pour le tableau (au lieu de listeners individuels)
        if (this.dom.tableBody) {
            // Édition inline via double-clic
            this.dom.tableBody.addEventListener('dblclick', this.handleTableDblClick.bind(this));
            this.dom.tableBody.addEventListener('click', this.handleTableClick.bind(this));
            this.dom.tableBody.addEventListener('mouseover', this.handleTableHover.bind(this));
            this.dom.tableBody.addEventListener('mouseout', this.handleTableMouseOut.bind(this));
        }

        // Bind sorting events on headers
        const sortableHeaders = document.querySelectorAll('th.sortable');
        sortableHeaders.forEach(header => {
            header.addEventListener('click', this.handleSort.bind(this));
        })

        // Filtres avec debouncing
        if (this.dom.searchInput) {
            this.dom.searchInput.addEventListener('input', this.debounce(this.handleSearch.bind(this), this.config.debounceDelay));
        }

        if (this.dom.filterRole) {
            this.dom.filterRole.addEventListener('change', this.debounce(this.handleFilterChange.bind(this), 100));
        }

        if (this.dom.filterClient) {
            this.dom.filterClient.addEventListener('change', this.debounce(this.handleFilterChange.bind(this), 100));
        }

        if (this.dom.filterStatus) {
            this.dom.filterStatus.addEventListener('change', this.debounce(this.handleFilterChange.bind(this), 100));
        }

        // Nettoyage automatique du cache quand on quitte la page
        window.addEventListener('beforeunload', () => this.cleanup());

        // Optimisation du scroll - Détection et optimisation
        this.setupScrollOptimization();
    }

    /**
     * Gestion centralisée des double-clics (inline editing)
     */
    handleTableDblClick(e) {
        const cell = e.target.closest('.editable');
        if (!cell) return;

        const field = cell.dataset.field;
        const userId = cell.dataset.id;

        this.startInlineEdit(cell, field, userId);
    }

    /**
     * Gestion centralisée des clics
     */
    handleTableClick(e) {
        const target = e.target;

        // Gestion des boutons d'action
        if (target.closest('.btn-action')) {
            const btn = target.closest('.btn-action');
            const userId = btn.closest('tr').dataset.userId;

            if (btn.querySelector('.bi-eye') || btn.querySelector('.bi-eye-fill')) {
                this.viewUserDetails(userId);
            } else if (btn.querySelector('.bi-trash')) {
                this.deleteUser(userId);
            } else if (btn.querySelector('.bi-box-arrow-in-right')) {
                this.impersonateUser(userId);
            }
        }
    }

    /**
     * Lazy loading des tooltips au survol
     */
    handleTableHover(e) {
        const tooltipTrigger = e.target.closest('[data-bs-toggle="tooltip"]');
        if (tooltipTrigger && !tooltipTrigger._tooltipInstance) {
            this.initTooltip(tooltipTrigger);
        }
    }

    handleTableMouseOut(e) {
        // Optionnel: nettoyer les tooltips après un délai
    }

    /**
     * Initialise un tooltip de manière lazy
     */
    initTooltip(element) {
        // Vérifier que Bootstrap est disponible
        if (typeof bootstrap === 'undefined' || typeof bootstrap.Tooltip === 'undefined') {
            console.warn('Bootstrap Tooltip non disponible');
            return;
        }

        if (this.tooltipPool.length > 0) {
            // Réutiliser un tooltip du pool
            const tooltip = this.tooltipPool.pop();
            tooltip._element = element;
            element._tooltipInstance = tooltip;
        } else {
            // Créer un nouveau tooltip seulement si nécessaire
            element._tooltipInstance = new bootstrap.Tooltip(element);
        }
    }

    /**
     * Debounce utility
     */
    debounce(func, delay) {
        let timer;
        return function(...args) {
            clearTimeout(timer);
            timer = setTimeout(() => func.apply(this, args), delay);
        };
    }

    /**
     * Chargement des utilisateurs avec pagination
     */
    async loadUsers(page = 1, useCache = true) {
        // Vérifier le cache
        const cacheKey = this.getCacheKey(page);
        if (useCache && this.state.cache.has(cacheKey)) {
            const cachedData = this.state.cache.get(cacheKey);
            this.displayUsers(cachedData.users);
            this.updatePagination(cachedData.pagination);
            return;
        }

        // Afficher l'indicateur de chargement
        this.showLoading();

        try {
            const params = new URLSearchParams({
                page: page,
                limit: this.config.itemsPerPage,
                search: this.state.filters.search,
                role: this.state.filters.role,
                client: this.state.filters.client,
                status: this.state.filters.status,
                sortBy: this.state.sorting.column || '',
                sortOrder: this.state.sorting.direction || ''
            });

            console.log('Fetching users from:', '/api/users/list?' + params);
            const response = await fetch('/api/users/list?' + params, {
                method: 'GET',
                headers: {'Accept': 'application/json'}
            });

            console.log('Response status:', response.status);
            const data = await response.json();
            console.log('Data received:', data);

            if (data.success) {
                console.log('Success! Users count:', data.users ? data.users.length : 0);
                // Mettre en cache (avec limite de taille)
                this.addToCache(cacheKey, data);

                // Afficher les données
                this.displayUsers(data.users);
                this.updatePagination(data.pagination);
                this.updateStats(data.users);

                // Déclencher un événement pour la compatibilité avec l'ancien code
                window.dispatchEvent(new CustomEvent('usersLoaded', {
                    detail: { users: data.users }
                }));

                // Mettre à jour l'état
                this.state.currentPage = page;
                this.state.totalPages = data.pagination.totalPages;
                this.state.totalUsers = data.pagination.total;
            }
        } catch (error) {
            console.error('Error loading users:', error);
            this.showError('Erreur lors du chargement des utilisateurs');
        } finally {
            this.hideLoading();
        }
    }

    /**
     * Gestion du cache LRU
     */
    getCacheKey(page) {
        return `${page}-${JSON.stringify(this.state.filters)}`;
    }

    addToCache(key, data) {
        // Limiter la taille du cache
        if (this.state.cache.size >= this.config.maxCacheSize) {
            // Supprimer le premier élément (le plus ancien)
            const firstKey = this.state.cache.keys().next().value;
            this.state.cache.delete(firstKey);
        }
        this.state.cache.set(key, data);
    }

    /**
     * Affichage optimisé des utilisateurs
     */
    displayUsers(users) {
        console.log('displayUsers appelé avec:', users);
        console.log('Nombre d\'utilisateurs:', users ? users.length : 0);
        console.log('tableBody:', this.dom.tableBody);

        if (!users || users.length === 0) {
            console.warn('Aucun utilisateur à afficher');
            this.dom.tableBody.innerHTML = `
                <tr>
                    <td colspan="11" class="text-center py-4">
                        <i class="bi bi-people text-muted" style="font-size: 2rem;"></i>
                        <p class="mt-2 text-muted">Aucun utilisateur trouvé</p>
                    </td>
                </tr>
            `;
            return;
        }

        console.log('Affichage de', users.length, 'utilisateurs');

        // Utiliser DocumentFragment pour optimiser les manipulations DOM
        const fragment = document.createDocumentFragment();

        users.forEach(user => {
            const row = this.createUserRow(user);
            fragment.appendChild(row);
        });

        // Nettoyer les anciens tooltips avant de remplacer le contenu
        this.cleanupTooltips();

        // Remplacer le contenu en une seule opération
        this.dom.tableBody.innerHTML = '';
        this.dom.tableBody.appendChild(fragment);

        // Observer les lignes pour le lazy rendering
        if (this.rowObserver) {
            this.dom.tableBody.querySelectorAll('tr').forEach(row => {
                this.rowObserver.observe(row);
            });
        }
    }

    /**
     * Création optimisée d'une ligne utilisateur
     */
    createUserRow(user) {
        const tr = document.createElement('tr');
        tr.dataset.userId = user.id;

        // Support both naming conventions: first_name/last_name and firstname/lastname
        const firstName = user.first_name || user.firstname || '';
        const lastName = user.last_name || user.lastname || '';
        const initials = ((firstName[0] || '') + (lastName[0] || '')).toUpperCase();
        const fullName = `${firstName} ${lastName}`.trim();
        const statusClass = user.status || 'active';
        const statusLabel = {
            'active': 'Actif',
            'inactive': 'Inactif',
            'archived': 'Archivé'
        }[statusClass] || 'Actif';

        // Debug pour Rayan Bakhou
        if (fullName.toLowerCase().includes('ryan') || fullName.toLowerCase().includes('bakhou')) {
            console.log('🔍 DEBUG Rayan Bakhou:', {
                id: user.id,
                name: fullName,
                salary: user.salary,
                tjm: user.tjm,
                marge_mensuelle: user.marge_mensuelle,
                taux_marge: user.taux_marge,
                cout_employeur: user.cout_employeur_mensuel,
                'marge === null': user.marge_mensuelle === null,
                'marge === undefined': user.marge_mensuelle === undefined,
                'marge !== null && !== undefined': user.marge_mensuelle !== null && user.marge_mensuelle !== undefined
            });
        }

        // Template optimisé et compact - Une ligne par user
        tr.innerHTML = `
            <td><div class="avatar-small">${initials}</div></td>
            <td>
                <div class="user-info">
                    <span class="country-flag">${user.country === 'France' ? '🇫🇷' : '🇨🇭'}</span>
                    <div class="user-details">
                        <span class="user-name" title="${fullName}">${fullName || 'N/A'}</span>
                    </div>
                </div>
            </td>
            <td class="editable" data-field="email" data-id="${user.id}" title="${user.email || '-'}">${user.email || '-'}</td>
            <td class="editable" data-field="role" data-id="${user.id}"><span class="badge" style="background-color: rgb(13, 110, 253); color: white;">${user.role || 'consultant'}</span></td>
            <td class="editable" data-field="client" data-id="${user.id}" data-client-id="${user.assignmentId || 0}" title="${user.client_name || '-'}">${user.client_name || '-'}</td>
            <td class="editable" data-field="salary" data-id="${user.id}">
                ${user.salary ? '€' + parseFloat(user.salary).toLocaleString('fr-FR') : '-'}
            </td>
            <td class="editable" data-field="tjm" data-id="${user.id}">
                ${user.tjm ? '€' + parseInt(user.tjm) : '-'}
            </td>
            <td title="Coût Employeur Mensuel" style="text-align: right;">
                ${user.cout_employeur_mensuel ? '€' + Math.round(user.cout_employeur_mensuel).toLocaleString('fr-FR') : '-'}
            </td>
            <td style="text-align: center;">
                ${user.marge_mensuelle !== null && user.marge_mensuelle !== undefined ?
                    `<span class="badge marge-badge ${user.marge_mensuelle < 0 || user.taux_marge < 0 ? 'bg-danger' : user.taux_marge > 30 ? 'bg-success' : user.taux_marge > 15 ? 'bg-warning' : 'bg-danger'}">
                        ${user.marge_mensuelle < 0 ? '-' : ''}€${Math.abs(Math.round(user.marge_mensuelle)).toLocaleString('fr-FR')} <small>${user.taux_marge < 0 ? '-' : ''}${Math.abs(Math.round(user.taux_marge || 0))}%</small>
                    </span>` : '-'
                }
            </td>
            <td style="text-align: center;">
                <span class="status-badge ${statusClass}">${statusLabel}</span>
            </td>
            <td style="white-space: nowrap; text-align: center;">
                <button class="btn btn-sm btn-glass btn-action" data-bs-toggle="tooltip" title="Voir et modifier">
                    <i class="bi bi-eye-fill"></i>
                </button>
                ${window.isAdmin && user.id !== window.currentUserId ? `
                <button class="btn btn-sm btn-glass btn-action" data-bs-toggle="tooltip" title="Impersonate">
                    <i class="bi bi-box-arrow-in-right"></i>
                </button>` : ''}
                <button class="btn btn-sm btn-glass btn-action text-danger" data-bs-toggle="tooltip" title="Supprimer">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;

        return tr;
    }

    /**
     * Gestion de la pagination
     */
    createPaginationContainer() {
        const container = document.createElement('div');
        container.id = 'paginationContainer';
        container.className = 'd-flex justify-content-between align-items-center mt-3';
        container.innerHTML = `
            <div class="pagination-info">
                <span id="paginationInfo">Page 1 sur 1</span>
            </div>
            <nav>
                <ul class="pagination mb-0" id="paginationControls"></ul>
            </nav>
        `;

        const tableCard = document.querySelector('.glass-card:has(#usersTable)');
        if (tableCard) {
            tableCard.appendChild(container);
        }

        this.dom.paginationContainer = container;
    }

    updatePagination(pagination) {
        if (!pagination) return;

        const info = document.getElementById('paginationInfo');
        if (info) {
            const start = (pagination.page - 1) * pagination.limit + 1;
            const end = Math.min(pagination.page * pagination.limit, pagination.total);
            info.textContent = `Affichage ${start}-${end} sur ${pagination.total} utilisateurs`;
        }

        const controls = document.getElementById('paginationControls');
        if (controls) {
            controls.innerHTML = this.generatePaginationHTML(pagination);

            // Bind pagination events
            controls.querySelectorAll('.page-link').forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const page = parseInt(e.target.dataset.page);
                    if (page && page !== this.state.currentPage) {
                        this.loadUsers(page);
                    }
                });
            });
        }
    }

    generatePaginationHTML(pagination) {
        let html = '';
        const maxButtons = 5;
        const currentPage = pagination.page;
        const totalPages = pagination.totalPages;

        // Bouton Précédent
        html += `
            <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                <a class="page-link" href="#" data-page="${currentPage - 1}">Précédent</a>
            </li>
        `;

        // Numéros de page
        let startPage = Math.max(1, currentPage - Math.floor(maxButtons / 2));
        let endPage = Math.min(totalPages, startPage + maxButtons - 1);

        if (endPage - startPage < maxButtons - 1) {
            startPage = Math.max(1, endPage - maxButtons + 1);
        }

        for (let i = startPage; i <= endPage; i++) {
            html += `
                <li class="page-item ${i === currentPage ? 'active' : ''}">
                    <a class="page-link" href="#" data-page="${i}">${i}</a>
                </li>
            `;
        }

        // Bouton Suivant
        html += `
            <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                <a class="page-link" href="#" data-page="${currentPage + 1}">Suivant</a>
            </li>
        `;

        return html;
    }

    /**
     * Gestion des filtres
     */
    handleSearch(e) {
        this.state.filters.search = e.target.value;
        this.state.cache.clear(); // Invalider le cache
        this.loadUsers(1, false);
    }

    handleFilterChange(e) {
        const filterType = e.target.id.replace('filter', '').toLowerCase();
        this.state.filters[filterType] = e.target.value;
        this.state.cache.clear(); // Invalider le cache
        this.loadUsers(1, false);
    }

    /**
     * Gestion du tri des colonnes
     */
    handleSort(e) {
        const header = e.currentTarget;
        const column = header.dataset.sort;

        // Determiner la direction du tri
        let direction = 'asc';
        if (this.state.sorting.column === column && this.state.sorting.direction === 'asc') {
            direction = 'desc';
        } else if (this.state.sorting.column === column && this.state.sorting.direction === 'desc') {
            // Reset le tri si on clique une troisième fois
            direction = null;
            column = null;
        }

        // Mettre à jour l'état
        this.state.sorting.column = column;
        this.state.sorting.direction = direction;

        // Mettre à jour l'UI
        this.updateSortIndicators();

        // Invalider le cache et recharger
        this.state.cache.clear();
        this.loadUsers(this.state.currentPage, false);
    }

    /**
     * Mettre à jour les indicateurs de tri dans l'interface
     */
    updateSortIndicators() {
        // Retirer toutes les classes de tri existantes
        document.querySelectorAll('th.sortable').forEach(th => {
            th.classList.remove('asc', 'desc');
            const icon = th.querySelector('.sort-indicator i');
            if (icon) {
                icon.className = 'bi bi-chevron-expand';
                icon.style.opacity = '0.5';
            }
        });

        // Ajouter la classe appropriée à la colonne triée
        if (this.state.sorting.column && this.state.sorting.direction) {
            const activeHeader = document.querySelector(`th[data-sort="${this.state.sorting.column}"]`);
            if (activeHeader) {
                activeHeader.classList.add(this.state.sorting.direction);
                const icon = activeHeader.querySelector('.sort-indicator i');
                if (icon) {
                    icon.style.opacity = '1';
                    if (this.state.sorting.direction === 'asc') {
                        icon.className = 'bi bi-chevron-up';
                    } else {
                        icon.className = 'bi bi-chevron-down';
                    }
                }
            }
        }
    }

    /**
     * Mise à jour des statistiques
     */
    updateStats(users) {
        // Calculer uniquement pour la page courante (pas de surcharge)
        const stats = {
            total: this.state.totalUsers,
            consultants: users.filter(u => u.role === 'consultant').length,
            totalSalary: users.reduce((sum, u) => sum + (parseFloat(u.salary) || 0), 0),
            avgTJM: 0
        };

        const usersWithTJM = users.filter(u => u.tjm > 0);
        if (usersWithTJM.length > 0) {
            stats.avgTJM = usersWithTJM.reduce((sum, u) => sum + parseFloat(u.tjm), 0) / usersWithTJM.length;
        }

        // Mettre à jour l'affichage
        if (this.dom.totalUsers) this.dom.totalUsers.textContent = stats.total;
        if (this.dom.totalConsultants) this.dom.totalConsultants.textContent = stats.consultants;
        if (this.dom.totalSalary) this.dom.totalSalary.textContent = '€' + stats.totalSalary.toLocaleString('fr-FR');
        if (this.dom.avgTJM) this.dom.avgTJM.textContent = '€' + Math.round(stats.avgTJM);
    }

    /**
     * Inline editing optimisé
     */
    startInlineEdit(cell, field, userId) {
        const currentValue = cell.textContent.trim().replace('€', '').replace(/\s/g, '').replace(',', '');

        if (field === 'client') {
            this.createInlineClientSelect(cell, userId, currentValue);
        } else if (field === 'role') {
            this.createInlineRoleSelect(cell, userId, currentValue);
        } else {
            this.createInlineInput(cell, field, userId, currentValue);
        }
    }

    createInlineInput(cell, field, userId, currentValue) {
        const input = document.createElement('input');
        input.type = field === 'email' ? 'email' : 'text';
        input.className = 'form-control form-control-sm';
        input.value = currentValue === '-' ? '' : currentValue;

        const originalContent = cell.innerHTML;
        cell.innerHTML = '';
        cell.appendChild(input);
        input.focus();
        input.select();

        const save = () => {
            this.saveInlineEdit(userId, field, input.value);
            cell.innerHTML = input.value ?
                (field === 'salary' || field === 'tjm' ? '€' + parseFloat(input.value).toLocaleString('fr-FR') : input.value)
                : '-';
        };

        const cancel = () => {
            cell.innerHTML = originalContent;
        };

        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') save();
            if (e.key === 'Escape') cancel();
        });

        input.addEventListener('blur', save);
    }

    createInlineClientSelect(cell, userId, currentValue) {
        const select = document.createElement('select');
        select.className = 'form-select form-select-sm';
        select.innerHTML = '<option value="0">-- Aucun --</option>';

        // Récupérer l'ID du client actuel depuis data-client-id
        const currentClientId = parseInt(cell.dataset.clientId) || 0;

        // Récupérer les clients depuis la variable globale
        const clients = window.clients || [];
        clients.forEach(client => {
            const selected = parseInt(client.id) === currentClientId ? 'selected' : '';
            select.innerHTML += `<option value="${client.id}" ${selected}>${client.name}</option>`;
        });

        const originalContent = cell.innerHTML;
        cell.innerHTML = '';
        cell.appendChild(select);
        select.focus();

        const save = () => {
            this.saveInlineEdit(userId, 'assignmentId', select.value);
            const selectedClient = clients.find(c => c.id == select.value);
            cell.textContent = selectedClient ? selectedClient.name : '-';
            // Mettre à jour le data-client-id pour la prochaine édition
            cell.dataset.clientId = select.value;
        };

        const cancel = () => {
            cell.innerHTML = originalContent;
        };

        select.addEventListener('change', save);
        select.addEventListener('blur', save);
        select.addEventListener('keypress', (e) => {
            if (e.key === 'Escape') cancel();
        });
    }

    createInlineRoleSelect(cell, userId, currentValue) {
        const select = document.createElement('select');
        select.className = 'form-select form-select-sm';

        const roles = [
            { value: 'admin', label: 'Admin' },
            { value: 'consultant', label: 'Consultant' },
            { value: 'user', label: 'User' },
            { value: 'employee', label: 'Employee' }
        ];

        const currentRole = cell.textContent.trim().toLowerCase();

        roles.forEach(role => {
            const selected = currentRole === role.label.toLowerCase() ? 'selected' : '';
            select.innerHTML += `<option value="${role.value}" ${selected}>${role.label}</option>`;
        });

        const originalContent = cell.innerHTML;
        cell.innerHTML = '';
        cell.appendChild(select);
        select.focus();

        const save = () => {
            this.saveInlineEdit(userId, 'role', select.value);
            const selectedRole = roles.find(r => r.value === select.value);
            cell.innerHTML = `<span class="badge" style="background-color: rgb(13, 110, 253); color: white;">${selectedRole.label}</span>`;
        };

        const cancel = () => {
            cell.innerHTML = originalContent;
        };

        select.addEventListener('change', save);
        select.addEventListener('blur', save);
        select.addEventListener('keypress', (e) => {
            if (e.key === 'Escape') cancel();
        });
    }

    async saveInlineEdit(userId, field, value) {
        const formData = new FormData();
        formData.append('user_id', userId);
        formData.append(field, value);

        try {
            const response = await fetch('/api/users/update-field', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();
            if (data.success) {
                this.showNotification('Modification enregistrée', 'success');
                // Invalider le cache pour cette page
                const cacheKey = this.getCacheKey(this.state.currentPage);
                this.state.cache.delete(cacheKey);
            } else {
                this.showNotification('Erreur de sauvegarde', 'error');
                this.loadUsers(this.state.currentPage, false); // Recharger
            }
        } catch (error) {
            console.error('Error:', error);
            this.showNotification('Erreur de connexion', 'error');
        }
    }

    /**
     * Actions utilisateur
     */
    async deleteUser(userId) {
        const confirmed = await GlassNotification.showConfirm('Êtes-vous sûr de vouloir supprimer cet utilisateur ?');
        if (!confirmed) return;

        try {
            const response = await fetch('/api/users/delete', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `user_id=${userId}`
            });

            const data = await response.json();
            if (data.success) {
                this.showNotification('Utilisateur supprimé', 'success');
                this.state.cache.clear(); // Invalider tout le cache
                this.loadUsers(this.state.currentPage, false);
            }
        } catch (error) {
            console.error('Error:', error);
            this.showNotification('Erreur lors de la suppression', 'error');
        }
    }

    async viewUserDetails(userId) {
        // Appeler la nouvelle fonction viewUser() qui gère le cache et l'affichage
        if (window.viewUser) {
            window.viewUser(userId);
        } else {
            console.error('viewUser() function not found');
            this.showNotification('Erreur: fonction d\'affichage non disponible', 'error');
        }
    }

    async editUser(userId) {
        // MISE À JOUR: Utilisation de la nouvelle modal glassmorphism viewUser()
        // Cette fonction redirige maintenant vers viewUser() qui gère la modal unifiée
        if (window.viewUser) {
            window.viewUser(userId);
        } else {
            console.error('viewUser function not available');
            this.showNotification('Erreur: fonction d\'affichage non disponible', 'error');
        }
    }

    // Méthode helper pour chercher un utilisateur dans le cache
    findUserInCache(userId) {
        for (let [key, data] of this.state.cache) {
            if (data.users) {
                const user = data.users.find(u => u.id == userId);
                if (user) return user;
            }
        }
        return null;
    }

    impersonateUser(userId) {
        window.impersonateUser(userId); // Utiliser la fonction existante pour l'instant
    }

    /**
     * Utilitaires UI
     */
    showLoading() {
        if (!this.dom.loadingIndicator) {
            this.dom.loadingIndicator = document.createElement('div');
            this.dom.loadingIndicator.className = 'text-center py-4';
            this.dom.loadingIndicator.innerHTML = `
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Chargement...</span>
                </div>
            `;
        }

        if (this.dom.tableBody) {
            this.dom.tableBody.innerHTML = '';
            this.dom.tableBody.appendChild(this.dom.loadingIndicator);
        }
    }

    hideLoading() {
        if (this.dom.loadingIndicator && this.dom.loadingIndicator.parentNode) {
            this.dom.loadingIndicator.remove();
        }
    }

    showNotification(message, type = 'info') {
        if (typeof showNotification !== 'undefined') {
            showNotification(message, type);
        } else {
            console.log(`[${type}] ${message}`);
        }
    }

    showError(message) {
        this.dom.tableBody.innerHTML = `
            <tr>
                <td colspan="11" class="text-center py-4">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle"></i> ${message}
                    </div>
                </td>
            </tr>
        `;
    }

    /**
     * Optimisation du scroll pour éviter les saccades
     */
    setupScrollOptimization() {
        let scrollTimer = null;
        let isScrolling = false;
        const scrollContainer = document.querySelector('.table-responsive') || window;

        // Fonction pour activer le mode scroll
        const startScrolling = () => {
            if (!isScrolling) {
                isScrolling = true;
                document.body.classList.add('scrolling');

                // Désactiver temporairement les tooltips pendant le scroll
                this.suspendTooltips();
            }
        };

        // Fonction pour désactiver le mode scroll
        const stopScrolling = () => {
            isScrolling = false;
            document.body.classList.remove('scrolling');

            // Réactiver les tooltips
            this.resumeTooltips();
        };

        // Event listener optimisé avec passive pour meilleures performances
        scrollContainer.addEventListener('scroll', (e) => {
            startScrolling();

            // Debounce pour détecter la fin du scroll
            clearTimeout(scrollTimer);
            scrollTimer = setTimeout(stopScrolling, 150);
        }, { passive: true });

        // Optimisation : Intersection Observer pour lazy loading des rows visibles
        if ('IntersectionObserver' in window) {
            this.setupLazyRendering();
        }
    }

    /**
     * Lazy rendering des lignes visibles uniquement
     */
    setupLazyRendering() {
        const options = {
            root: document.querySelector('.table-responsive'),
            rootMargin: '100px',
            threshold: 0
        };

        this.rowObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    // Activer le rendu complet pour les lignes visibles
                    entry.target.classList.add('visible');
                    // Initialiser les tooltips pour cette ligne seulement
                    const tooltipTriggers = entry.target.querySelectorAll('[data-bs-toggle="tooltip"]:not(._tooltipInstance)');
                    tooltipTriggers.forEach(el => {
                        requestIdleCallback(() => this.initTooltip(el));
                    });
                } else {
                    // Désactiver les éléments non visibles pour économiser les ressources
                    entry.target.classList.remove('visible');
                }
            });
        }, options);
    }

    /**
     * Suspendre temporairement les tooltips
     */
    suspendTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            if (el._tooltipInstance) {
                el._tooltipInstance.disable();
            }
        });
    }

    /**
     * Réactiver les tooltips
     */
    resumeTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            if (el._tooltipInstance) {
                el._tooltipInstance.enable();
            }
        });
    }

    /**
     * Nettoyage mémoire
     */
    cleanupTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            if (el._tooltipInstance) {
                const tooltip = el._tooltipInstance;
                tooltip.dispose();
                // Ajouter au pool pour réutilisation
                if (this.tooltipPool.length < 20) {
                    this.tooltipPool.push(tooltip);
                }
                el._tooltipInstance = null;
            }
        });
    }

    cleanup() {
        // Nettoyer tous les tooltips
        this.cleanupTooltips();

        // Vider le cache
        this.state.cache.clear();

        // Nettoyer les timers
        Object.values(this.timers).forEach(timer => clearTimeout(timer));

        // Libérer les références DOM
        this.dom = {};

        // Vider le pool de tooltips
        this.tooltipPool = [];

        console.log('Users Manager cleaned up');
    }
}

// Initialiser le gestionnaire quand le DOM est prêt
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        window.usersManager = new UsersManager();
    });
} else {
    window.usersManager = new UsersManager();
}

// Export pour utilisation dans d'autres modules
window.UsersManager = UsersManager;