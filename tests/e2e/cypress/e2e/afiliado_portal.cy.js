// Flujo: Afiliado → «Mi estado de cuenta» (Mi cuenta) y «Mi línea de hoy».
describe('Afiliado: portal', () => {
    beforeEach(() => cy.loginAs('member'));

    it('ve su estado de cuenta con sus cobros y recibos', () => {
        cy.visit('/dashboard');
        cy.assertRendered();
        cy.contains('aside a', 'Mi estado de cuenta').click();
        cy.location('pathname').should('eq', '/my-account');
        cy.assertRendered();
        cy.contains('Aporte mensual E2E');
        cy.contains('Cuota pendiente E2E');
        cy.contains('REC-');
        cy.contains('Bs 150.00');   // cobrado
        cy.contains('Bs 50.00');    // saldo
        cy.contains('Descargar PDF');
        cy.screenshot('mi-cuenta', { capture: 'viewport' });
    });

    it('ve su línea asignada de hoy', () => {
        cy.visit('/dashboard');
        cy.contains('aside a', 'Mi línea de hoy').click();
        cy.location('pathname').should('eq', '/my-line');
        cy.assertRendered();
        cy.contains(/Línea\s+E|\bE\b/);
        cy.contains('Parada E2E 1');
        cy.screenshot('mi-linea-hoy', { capture: 'viewport' });
    });

    it('no puede entrar a módulos de gestión (403)', () => {
        cy.request({ url: '/members', failOnStatusCode: false }).its('status').should('eq', 403);
        cy.request({ url: '/users', failOnStatusCode: false }).its('status').should('eq', 403);
    });
});
