/**
 * Module Users Enhanced - Gestion avancée des utilisateurs
 */

// Variables globales - Utiliser window pour éviter les conflits
window.allUsers = window.allUsers || [];
window.filteredUsers = window.filteredUsers || [];
window.currentFilter = window.currentFilter || 'all';
window.userDocuments = window.userDocuments || {};
window.expandedUsers = window.expandedUsers || new Set();

// Calcul de marge avec simulation 18 jours travaillés
function calculateMargin(user) {
    const WORKING_DAYS = 18; // Base de calcul sur 18 jours travaillés par mois

    // Inter-contrats : TJM = 0, coût pur négatif
    if (user.assignmentId === 7) {
        // Calculer le coût selon le pays d'attachement
        return -calculateEmployeeCost(user);
    } else if (user.contractType === 'Freelance') {
        // Pour les freelances : TJM * 18 jours * marge (généralement 5-10%)
        const tjm = parseFloat(user.tjm) || 0;
        const marginRate = parseFloat(user.freelance_margin_percentage) || 5;
        const monthlyRevenue = tjm * WORKING_DAYS;
        return monthlyRevenue * (marginRate / 100);
    } else if (user.contractType === 'CDI' || user.contractType === 'Alternance') {
        // Pour CDI/Alternance : (TJM * 18 jours) - (salaire + charges)
        const tjm = parseFloat(user.tjm) || 0;
        const salary = parseFloat(user.salary) || 0;
        const monthlyRevenue = tjm * WORKING_DAYS;

        // Charges patronales approximatives (45% du salaire brut)
        const charges = salary * 0.45;
        const totalCost = salary + charges;

        return monthlyRevenue - totalCost;
    } else if (user.role === 'staff' || user.role === 'admin' || user.role === 'accountant') {
        // Staff : coût pur (négatif)
        const salary = parseFloat(user.salary) || 0;
        const charges = salary * 0.45;
        return -(salary + charges);
    }

    return 0;
}

// Calcul du coût total d'un employé selon son pays d'attachement
function calculateEmployeeCost(user) {
    const salary = parseFloat(user.salary) || 0;

    // Déterminer le pays d'attachement depuis la BDD
    const country = user.country_attachment || 'CH';

    if (country === 'FR') {
        // Charges patronales françaises (environ 45%)
        const charges = salary * 0.45;
        return salary + charges;
    } else {
        // Charges suisses : AVS + LPP + autres charges
        const avsRate = parseFloat(user.avs_rate) || 5.15;
        const lppRate = parseFloat(user.lpp_rate) || 8.00;
        const otherCharges = 5; // Autres charges (LAA, APG, etc.)
        const totalRate = (avsRate + lppRate + otherCharges) / 100;
        return salary * (1 + totalRate);
    }
}

// Obtenir le pays d'attachement
function getEmployeeCountry(user) {
    // Utilisation du champ de la base de données
    return user.country_attachment || 'CH';
}

// Calcul du taux de marge
function calculateMarginRate(user) {
    const WORKING_DAYS = 18;

    // Inter-contrats : TJM = 0, donc pas de revenue
    if (user.assignmentId === 7) {
        return 0; // Pas de taux de marge pour inter-contrats
    }

    const tjm = parseFloat(user.tjm) || 0;
    const revenue = tjm * WORKING_DAYS;

    if (revenue === 0) return 0;

    const margin = calculateMargin(user);
    return Math.round((margin / revenue) * 100);
}

// Charger les documents d'un utilisateur
async function loadUserDocuments(userId) {
    try {
        // Charger les documents légaux
        const docsResponse = await fetch(`/api/v1/documents?action=getUserDocuments&userId=${userId}`, {
            credentials: 'same-origin'
        });

        // Charger les fiches de paie
        const payslipsResponse = await fetch(`/api/v1/documents?action=getUserPayslips&userId=${userId}`, {
            credentials: 'same-origin'
        });

        const docs = await docsResponse.json();
        const payslips = await payslipsResponse.json();

        userDocuments[userId] = {
            legal: docs.documents || [],
            payslips: payslips.payslips || []
        };

        return userDocuments[userId];
    } catch (error) {
        console.error('Erreur chargement documents:', error);
        return { legal: [], payslips: [] };
    }
}

// Afficher les documents dans un modal
function showUserDocuments(userId) {
    const user = allUsers.find(u => u.id === userId);
    if (!user) return;

    // Créer le modal s'il n'existe pas
    let modal = document.getElementById('userDocumentsModal');
    if (!modal) {
        modal = createDocumentsModal();
        document.body.appendChild(modal);
    }

    // Charger et afficher les documents
    loadUserDocuments(userId).then(docs => {
        updateDocumentsModal(user, docs);
        const bsModal = new bootstrap.Modal(modal);
        bsModal.show();
    });
}

// Créer le modal pour les documents
function createDocumentsModal() {
    const modal = document.createElement('div');
    modal.className = 'modal fade';
    modal.id = 'userDocumentsModal';
    modal.setAttribute('tabindex', '-1');
    modal.setAttribute('data-bs-backdrop', 'true');
    modal.innerHTML = `
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-gradient bg-primary text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-folder-fill me-2"></i>
                        Documents
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <ul class="nav nav-pills mb-4" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#legalDocs">
                                <i class="bi bi-file-earmark-text-fill me-1"></i>
                                Documents légaux
                                <span class="badge bg-primary ms-1" id="legalCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#payslipDocs">
                                <i class="bi bi-cash-coin me-1"></i>
                                Fiches de paie
                                <span class="badge bg-success ms-1" id="payslipCount">0</span>
                            </button>
                        </li>
                    </ul>
                    <div class="tab-content">
                        <div class="tab-pane fade show active" id="legalDocs">
                            <div class="row g-3" id="legalDocsGrid">
                                <!-- Documents légaux -->
                            </div>
                        </div>
                        <div class="tab-pane fade" id="payslipDocs">
                            <div class="row g-3" id="payslipsGrid">
                                <!-- Fiches de paie -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;

    // Ajouter du CSS spécifique pour ce modal
    if (!document.getElementById('documentsModalStyles')) {
        const style = document.createElement('style');
        style.id = 'documentsModalStyles';
        style.textContent = `
            #userDocumentsModal .document-card {
                cursor: pointer;
                transition: all 0.3s ease;
                border: 1px solid #e9ecef;
            }
            #userDocumentsModal .document-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 5px 15px rgba(0,0,0,0.1);
                border-color: #0d6efd;
            }
            #userDocumentsModal .nav-pills .nav-link {
                color: #6c757d;
                border-radius: 20px;
                padding: 8px 16px;
                margin-right: 8px;
            }
            #userDocumentsModal .nav-pills .nav-link:hover {
                background-color: #f8f9fa;
            }
            #userDocumentsModal .nav-pills .nav-link.active {
                background-color: #0d6efd;
                color: white;
            }
        `;
        document.head.appendChild(style);
    }

    return modal;
}

// Mettre à jour le contenu du modal documents
function updateDocumentsModal(user, docs) {
    const modalTitle = document.querySelector('#userDocumentsModal .modal-title');
    const firstName = user.first_name || user.firstname || '';
    const lastName = user.last_name || user.lastname || '';
    modalTitle.innerHTML = `
        <i class="bi bi-folder-fill me-2"></i>
        Documents - ${firstName} ${lastName}
    `;

    // Documents légaux
    const legalGrid = document.getElementById('legalDocsGrid');
    const legalCount = document.getElementById('legalCount');
    legalCount.textContent = docs.legal.length;

    if (docs.legal.length > 0) {
        legalGrid.innerHTML = docs.legal.map(doc => createDocumentCard(doc, 'legal')).join('');
    } else {
        legalGrid.innerHTML = `
            <div class="col-12 text-center py-4">
                <i class="bi bi-folder-x display-4 text-muted"></i>
                <p class="text-muted mt-2">Aucun document légal</p>
            </div>
        `;
    }

    // Fiches de paie
    const payslipsGrid = document.getElementById('payslipsGrid');
    const payslipCount = document.getElementById('payslipCount');
    payslipCount.textContent = docs.payslips.length;

    if (docs.payslips.length > 0) {
        payslipsGrid.innerHTML = docs.payslips.map(doc => createDocumentCard(doc, 'payslip')).join('');
    } else {
        payslipsGrid.innerHTML = `
            <div class="col-12 text-center py-4">
                <i class="bi bi-cash-stack display-4 text-muted"></i>
                <p class="text-muted mt-2">Aucune fiche de paie</p>
            </div>
        `;
    }
}

// Créer une carte de document
function createDocumentCard(doc, type) {
    const icon = type === 'payslip' ? 'bi-cash-coin' : getDocumentIcon(doc.type || doc.category);
    const color = type === 'payslip' ? '#198754' : getDocumentColor(doc.type || doc.category);

    // Utiliser le bon nom selon ce qui est disponible (priorité aux noms lisibles)
    const docName = doc.original_name || doc.display_name || doc.name || doc.filename || 'Document sans nom';
    const docDate = doc.created_at || doc.upload_date || doc.uploaded_at;

    return `
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 document-card" ondblclick="viewDocument(${doc.id})">
                <div class="card-body text-center">
                    <i class="${icon} display-4 mb-3" style="color: ${color}"></i>
                    <h6 class="card-title text-truncate" title="${docName}">${docName}</h6>
                    <p class="text-muted small mb-2">
                        ${doc.size ? formatFileSize(doc.size) : ''}
                    </p>
                    <p class="text-muted small">
                        ${docDate ? formatDate(docDate) : ''}
                    </p>
                    <div class="btn-group btn-group-sm">
                        <button class="btn btn-outline-primary" onclick="viewDocument(${doc.id})" title="Voir">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button class="btn btn-outline-primary" onclick="downloadDocument(${doc.id})" title="Télécharger">
                            <i class="bi bi-download"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
}

// Obtenir l'icône selon le type de document
function getDocumentIcon(type) {
    if (!type) return 'bi-file-earmark';

    // Normaliser le type
    const normalizedType = type.toLowerCase().replace(/\./g, '');

    const icons = {
        'pdf': 'bi-file-earmark-pdf',
        'doc': 'bi-file-earmark-word',
        'docx': 'bi-file-earmark-word',
        'xls': 'bi-file-earmark-excel',
        'xlsx': 'bi-file-earmark-excel',
        'png': 'bi-file-earmark-image',
        'jpg': 'bi-file-earmark-image',
        'jpeg': 'bi-file-earmark-image',
        'gif': 'bi-file-earmark-image',
        'txt': 'bi-file-earmark-text',
        'contract': 'bi-file-earmark-text-fill',
        'payslip': 'bi-cash-coin',
        'invoice': 'bi-receipt',
        'report': 'bi-file-earmark-bar-graph'
    };
    return icons[normalizedType] || 'bi-file-earmark';
}

// Obtenir la couleur selon le type
function getDocumentColor(type) {
    if (!type) return '#6c757d';

    // Normaliser le type
    const normalizedType = type.toLowerCase().replace(/\./g, '');

    const colors = {
        'pdf': '#dc3545',
        'doc': '#0d6efd',
        'docx': '#0d6efd',
        'xls': '#198754',
        'xlsx': '#198754',
        'png': '#6f42c1',
        'jpg': '#6f42c1',
        'jpeg': '#6f42c1',
        'gif': '#6f42c1',
        'txt': '#6c757d',
        'contract': '#0dcaf0',
        'payslip': '#198754',
        'invoice': '#ffc107',
        'report': '#fd7e14'
    };
    return colors[normalizedType] || '#6c757d';
}

// Visualiser un document
function viewDocument(docId) {
    // Ouvrir dans un nouvel onglet
    window.open(`/api/v1/documents/view/${docId}`, '_blank');
}

// Télécharger un document
function downloadDocument(docId) {
    window.location.href = `/api/v1/documents/download/${docId}`;
}

// Formater la taille de fichier
function formatFileSize(bytes) {
    if (!bytes) return '';
    const sizes = ['Octets', 'Ko', 'Mo', 'Go'];
    const i = Math.floor(Math.log(bytes) / Math.log(1024));
    return Math.round(bytes / Math.pow(1024, i) * 100) / 100 + ' ' + sizes[i];
}

// Formater la date
function formatDate(dateStr) {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    return date.toLocaleDateString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric'
    });
}

// Mettre à jour les compteurs avec gestion d'Anis
function updateCounts() {
    // Compter sans doublon pour le total
    const uniqueUsers = new Set(allUsers.map(u => u.id));
    document.getElementById('countAll').textContent = uniqueUsers.size;

    // Staff (incluant Anis)
    const staffCount = allUsers.filter(u => {
        const firstName = u.first_name || u.firstname || '';
        const lastName = u.last_name || u.lastname || '';
        return u.role === 'admin' || u.role === 'staff' || u.role === 'accountant' ||
            (firstName === 'Anis' && lastName === 'BELKASSEM');
    }).length;
    document.getElementById('countStaff').textContent = staffCount;

    // CDI
    document.getElementById('countCDI').textContent =
        allUsers.filter(u => u.role === 'consultant' && u.contractType === 'CDI').length;

    // Freelances
    document.getElementById('countFreelance').textContent =
        allUsers.filter(u => u.contractType === 'Freelance').length;

    // Alternants (incluant Anis)
    document.getElementById('countAlternant').textContent =
        allUsers.filter(u => u.contractType === 'Alternance').length;

    // Inter-contrats
    document.getElementById('countInterContrats').textContent =
        allUsers.filter(u => u.assignmentId === 7).length;
}

// Export des fonctions pour utilisation globale
window.calculateMargin = calculateMargin;
window.calculateMarginRate = calculateMarginRate;
window.showUserDocuments = showUserDocuments;
window.updateCounts = updateCounts;