// Flujo: Administrador → crear usuario → la contraseña temporal obliga a cambiarla al ingresar.
const stamp = String(Date.now()).slice(-7);
const correo = `nuevo.${stamp}@e2e.test`;
const temporal = 'Temporal2026ab';
const definitiva = 'Definitiva2026cd';

describe('Administrador: usuarios y contraseña temporal', () => {
    it('crea un usuario secretario con contraseña inicial', () => {
        cy.loginAs('admin');
        cy.visit('/users');
        cy.contains('h1', 'Usuarios');
        cy.assertRendered();

        cy.contains('button', 'Agregar usuario').click();
        cy.get('#user-name').type(`Usuario Cypress ${stamp}`);
        cy.get('#user-email').type(correo);
        cy.get('#user-role').select('secretary');
        cy.get('#user-password').type(temporal, { log: false });
        cy.screenshot('usuario-formulario', { capture: 'viewport' });
        cy.contains('button', /^Guardar/).click();

        cy.contains('[role=status], .bg-green-50', /Usuario creado/i);
        cy.contains(correo);
        cy.contains('tr', correo).should('contain', 'Contraseña temporal');
    });

    it('con la contraseña temporal solo puede cambiarla (todo lo demás redirige al perfil)', () => {
        cy.clearAllCookies();
        cy.loginUi(correo, temporal);
        cy.location('pathname').should('eq', '/profile');
        cy.contains(/cambiar tu contraseña|contraseña temporal/i);
        cy.assertRendered();

        cy.visit('/members');
        cy.location('pathname').should('eq', '/profile');
        cy.screenshot('contrasena-temporal-obliga-cambio', { capture: 'viewport' });

        cy.get('#current_password').type(temporal, { log: false });
        cy.get('#password').type(definitiva, { log: false });
        cy.get('#password_confirmation').type(definitiva, { log: false });
        cy.contains('button', /Guardar|Actualizar/).click();
        cy.contains(/guardad|actualizad/i);

        cy.visit('/members');
        cy.location('pathname').should('eq', '/members');
        cy.contains('h1', 'Afiliados');
        cy.screenshot('contrasena-cambiada-acceso-normal', { capture: 'viewport' });
    });
});
