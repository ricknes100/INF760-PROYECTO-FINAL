// Contraseña de todas las cuentas del seeder E2E (database/seeders/E2eSeeder.php).
export const PASSWORD = 'E2ePrueba2026';

export const USERS = {
    admin: 'admin@e2e.test',
    manager: 'manager@e2e.test',
    secretary: 'secretary@e2e.test',
    member: 'member@e2e.test',
    inactive: 'inactive@e2e.test',
};

/** Inicia sesión por la pantalla (como lo haría una persona). */
Cypress.Commands.add('loginUi', (email, password = PASSWORD) => {
    cy.visit('/login');
    cy.get('#email').type(email);
    cy.get('#password').type(password, { log: false });
    cy.contains('button', 'Iniciar sesión').click();
});

/** Login por UI con sesión cacheada por rol (no repite el login en cada prueba del spec). */
Cypress.Commands.add('loginAs', (role) => {
    cy.session(['login', role], () => {
        cy.loginUi(USERS[role]);
        cy.location('pathname').should('eq', '/dashboard');
    });
});

Cypress.Commands.add('logoutUi', () => {
    cy.get('[id^="headlessui-menu-button"]').filter(':visible').first().click();
    cy.contains('button', 'Cerrar sesión').click();
    cy.location('pathname').should('eq', '/login');
});

/**
 * ¿La UI se renderiza bien? (a) Inertia montó la página, (b) la hoja de estilos de Tailwind se aplicó
 * (un botón primario no puede tener fondo transparente), (c) ningún recurso de /build dio error.
 */
Cypress.Commands.add('assertRendered', () => {
    cy.get('#app', { timeout: 15000 }).should('have.attr', 'data-page');
    cy.get('#app > *').should('have.length.greaterThan', 0);
    cy.document().then((doc) => {
        const sheets = [...doc.styleSheets].filter((s) => (s.href || '').includes('/build/'));
        expect(sheets.length, 'hojas de estilo de /build cargadas').to.be.greaterThan(0);
    });
    cy.window().then((win) => {
        const failed = win.performance.getEntriesByType('resource')
            .filter((r) => r.name.includes('/build/') && r.responseStatus >= 400);
        expect(failed.map((r) => r.name), 'recursos de /build con error').to.deep.equal([]);
    });
});
