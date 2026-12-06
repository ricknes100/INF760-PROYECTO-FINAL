// Flujo: credenciales inválidas y usuario inactivo.
describe('Inicio de sesión: errores', () => {
    beforeEach(() => cy.clearAllCookies());

    it('contraseña incorrecta muestra el error y no inicia sesión', () => {
        cy.loginUi('secretary@e2e.test', 'ContrasenaIncorrecta1');
        cy.location('pathname').should('eq', '/login');
        cy.get('form').contains(/credentials|credenciales/i);
        cy.assertRendered();
        cy.screenshot('login-credenciales-invalidas', { capture: 'viewport' });
    });

    it('correo inexistente muestra el mismo error genérico', () => {
        cy.loginUi('no-existe@e2e.test', 'CualquierClave123');
        cy.location('pathname').should('eq', '/login');
        cy.get('form').contains(/credentials|credenciales/i);
    });

    it('usuario inactivo no entra aunque la contraseña sea correcta', () => {
        cy.loginUi('inactive@e2e.test');
        cy.location('pathname').should('eq', '/login');
        cy.get('form').contains(/desactivad|inactiv/i);
        cy.screenshot('login-usuario-inactivo', { capture: 'viewport' });
    });

    it('las rutas protegidas redirigen al login sin sesión', () => {
        cy.visit('/dashboard');
        cy.location('pathname').should('eq', '/login');
        cy.request({ url: '/register', failOnStatusCode: false }).its('status').should('eq', 404);
    });
});
