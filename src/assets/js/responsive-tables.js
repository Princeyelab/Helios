/**
 * Responsive Tables Handler for Helios ESN
 * Convertit les tables complexes en format cards sur mobile
 */

document.addEventListener('DOMContentLoaded', function() {

    // Fonction pour convertir une table en cards sur mobile
    function makeTableResponsive(table) {
        if (window.innerWidth > 768) {
            return; // Ne rien faire sur desktop
        }

        // Vérifier si la table a déjà été traitée
        if (table.dataset.responsive === 'true') {
            return;
        }

        // Marquer la table comme traitée
        table.dataset.responsive = 'true';

        // Récupérer les headers
        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());

        // Créer un conteneur pour les cards
        const cardContainer = document.createElement('div');
        cardContainer.className = 'd-block d-md-none';
        cardContainer.setAttribute('aria-label', 'Mobile view of table data');

        // Traiter chaque ligne du tbody
        const rows = table.querySelectorAll('tbody tr');
        rows.forEach(row => {
            const card = createCardFromRow(row, headers);
            cardContainer.appendChild(card);
        });

        // Insérer les cards après la table
        table.parentNode.insertBefore(cardContainer, table.nextSibling);

        // Cacher la table sur mobile, afficher sur desktop
        table.classList.add('d-none', 'd-md-table');
    }

    // Créer une card à partir d'une ligne de table
    function createCardFromRow(row, headers) {
        const card = document.createElement('div');
        card.className = 'card mb-3 shadow-sm';

        const cardBody = document.createElement('div');
        cardBody.className = 'card-body';

        const cells = row.querySelectorAll('td');
        cells.forEach((cell, index) => {
            if (index < headers.length) {
                const rowDiv = document.createElement('div');
                rowDiv.className = 'd-flex justify-content-between align-items-center mb-2';

                const label = document.createElement('span');
                label.className = 'fw-semibold text-muted small';
                label.textContent = headers[index] + ':';

                const value = document.createElement('span');
                value.innerHTML = cell.innerHTML;
                value.className = 'text-end';

                // Gérer les boutons et badges spécialement
                if (cell.querySelector('.btn')) {
                    value.className = 'd-flex gap-1 justify-content-end';
                }

                rowDiv.appendChild(label);
                rowDiv.appendChild(value);
                cardBody.appendChild(rowDiv);

                // Ajouter un séparateur sauf pour le dernier élément
                if (index < cells.length - 1) {
                    const hr = document.createElement('hr');
                    hr.className = 'my-2 opacity-25';
                    cardBody.appendChild(hr);
                }
            }
        });

        card.appendChild(cardBody);
        return card;
    }

    // Tables spécifiques à transformer
    const tablesToTransform = [
        '.table-consultants',  // Table des consultants dans CRA
        '.table-users',        // Table des utilisateurs
        '.table-clients',      // Table des clients
        '.table-invoices',     // Table des factures
        '.table-primes'        // Table des primes
    ];

    // Appliquer la transformation aux tables identifiées
    tablesToTransform.forEach(selector => {
        document.querySelectorAll(selector).forEach(table => {
            makeTableResponsive(table);
        });
    });

    // Gérer le changement d'orientation et le redimensionnement
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            // Réinitialiser et réappliquer si nécessaire
            document.querySelectorAll('[data-responsive="true"]').forEach(table => {
                table.dataset.responsive = 'false';

                // Supprimer les cards existantes
                const nextSibling = table.nextSibling;
                if (nextSibling && nextSibling.classList && nextSibling.classList.contains('d-block')) {
                    nextSibling.remove();
                }

                // Réafficher la table
                table.classList.remove('d-none', 'd-md-table');

                // Réappliquer la transformation si nécessaire
                makeTableResponsive(table);
            });
        }, 250);
    });

    // Tables avec scroll horizontal pour données complexes
    document.querySelectorAll('.table-complex').forEach(table => {
        if (!table.closest('.table-responsive')) {
            const wrapper = document.createElement('div');
            wrapper.className = 'table-responsive-sm';
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        }
    });

    // Améliorer les tables avec beaucoup de colonnes
    document.querySelectorAll('table').forEach(table => {
        const thCount = table.querySelectorAll('thead th').length;

        // Si plus de 6 colonnes, forcer le scroll horizontal sur mobile
        if (thCount > 6) {
            if (!table.closest('.table-responsive')) {
                const wrapper = document.createElement('div');
                wrapper.className = 'table-responsive';
                table.parentNode.insertBefore(wrapper, table);
                wrapper.appendChild(table);

                // Ajouter un indicateur de scroll
                if (window.innerWidth < 768) {
                    const scrollHint = document.createElement('div');
                    scrollHint.className = 'text-muted small text-center mt-1';
                    scrollHint.innerHTML = '<i class="bi bi-arrow-left-right me-1"></i>Glissez pour voir plus';
                    wrapper.parentNode.insertBefore(scrollHint, wrapper.nextSibling);
                }
            }
        }
    });
});

// Export pour utilisation avec Alpine.js si nécessaire
window.ResponsiveTables = {
    refresh: function() {
        document.querySelectorAll('table').forEach(table => {
            if (!table.dataset.responsive) {
                makeTableResponsive(table);
            }
        });
    }
};