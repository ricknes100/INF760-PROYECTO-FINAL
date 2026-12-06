// Flujo: Gerente intenta abrir /members y /lines → 403 (no tiene members.view ni lines.view).
describe('Gerente: acceso denegado a módulos ajenos', () => {
    beforeEach(() => cy.loginAs('manager'));

    ['/members', '/lines'].forEach((ruta) => {
        it(`GET ${ruta} responde 403`, () => {
            cy.request({ url: ruta, failOnStatusCode: false }).its('status').should('eq', 403);
            cy.visit(ruta, { failOnStatusCode: false });
            cy.contains('403');
            cy.screenshot(`acceso-denegado${ruta.replace('/', '-')}`, { capture: 'viewport' });
        });
    });

    it('no ve enlaces a Afiliados ni Líneas en el menú', () => {
        cy.visit('/dashboard');
        cy.assertRendered();
        cy.contains('aside a', 'Afiliados').should('not.exist');
        cy.contains('aside a', 'Líneas').should('not.exist');
    });
});
