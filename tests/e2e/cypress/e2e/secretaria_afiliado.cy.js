// Flujo: Secretaria → login → registrar afiliado con documentos → activarlo → cobro → pago → recibo.
const stamp = String(Date.now());
const ci = `8${stamp.slice(-6)}`;
const afiliado = { nombre: 'Prueba', paterno: 'Cypress', materno: 'Afiliado', correo: `afiliado.${stamp}@e2e.test` };
// PDF y PNG mínimos pero válidos (el servidor valida el contenido real, no solo la extensión).
const PDF = '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n';
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHvHq2wAAAABJRU5ErkJggg==';

describe('Secretaria: afiliado, cobro y recibo', () => {
    it('inicia sesión como secretaria', () => {
        cy.loginUi('secretary@e2e.test');
        cy.location('pathname').should('eq', '/dashboard');
        cy.assertRendered();
    });

    it('registra un afiliado con documentos', () => {
        cy.loginAs('secretary');
        cy.visit('/members');
        cy.contains('h1', 'Afiliados');
        cy.assertRendered();

        cy.contains('button', 'Agregar afiliado').click();
        cy.contains('Nuevo Afiliado');
        cy.get('#firstName').type(afiliado.nombre);
        cy.get('#firstSurname').type(afiliado.paterno);
        cy.get('#secondSurname').type(afiliado.materno);
        cy.get('#ci').type(ci);
        cy.get('#birthDate').type('1990-05-20');
        cy.get('#phone').type('71234567');
        cy.get('#email').type(afiliado.correo);
        cy.get('#nroLicense').type(`LIC${stamp.slice(-7)}`);
        cy.get('#expirationDate').type('2031-12-31');

        cy.get('input[type=file][multiple]').selectFile([
            { contents: Cypress.Buffer.from(PDF), fileName: 'carnet.pdf', mimeType: 'application/pdf' },
            { contents: Cypress.Buffer.from(PNG, 'base64'), fileName: 'licencia.png', mimeType: 'image/png' },
        ], { force: true });
        cy.contains('carnet.pdf');
        cy.contains('licencia.png');

        cy.screenshot('afiliado-formulario-lleno', { capture: 'viewport' });
        cy.contains('button', 'Guardar afiliado').click();

        cy.contains('[role=status]', /afiliado/i);
        cy.get('input[placeholder="Buscar por nombre, apellido o CI"]').type(`${ci}{enter}`);
        cy.contains('td', ci);
        cy.screenshot('afiliado-registrado', { capture: 'viewport' });
    });

    it('activa al afiliado, crea un cobro y registra su pago con recibo', () => {
        cy.loginAs('secretary');

        // Activar (los cobros se generan solo para afiliados activos).
        cy.visit('/members');
        cy.get('input[placeholder="Buscar por nombre, apellido o CI"]').type(`${ci}{enter}`);
        cy.contains('tr', ci).within(() => cy.get('button[aria-label="Más acciones"]').click());
        cy.contains('button', 'Marcar como activo').click();
        cy.contains('tr', ci).should('contain', 'activo');

        // Cobro nuevo.
        cy.visit('/charges');
        cy.contains('h1', 'Cobros');
        cy.contains('button', 'Agregar cobro').click();
        cy.get('#name').type(`Cuota Cypress ${stamp.slice(-5)}`);
        cy.get('#description').type('Cobro creado por la prueba E2E');
        cy.get('#amount').type('75');
        cy.contains('button', 'Guardar cobro').click();
        cy.contains('tr', `Cuota Cypress ${stamp.slice(-5)}`).within(() => {
            cy.get('button.btn-icon').eq(1).click();   // ícono de usuario: pagos del cobro
        });

        // Pago del afiliado nuevo.
        cy.contains(afiliado.paterno);
        cy.get('input[v-model], input[type=search], input[type=text]').filter(':visible').first().type(afiliado.paterno);
        cy.contains('button', 'Registrar pago').click();
        cy.get('select').filter(':visible').last().select('efectivo');
        cy.screenshot('cobro-registrar-pago', { capture: 'viewport' });
        cy.contains('button', /^(Registrar|Confirmar|Guardar)/).filter(':visible').last().click();

        // Recibo: el enlace abre una pestaña nueva; se verifica la respuesta (PDF).
        cy.contains('Pago registrado correctamente');
        cy.contains('button', 'Ver comprobante').click();
        cy.contains('a', 'Recibo').should('have.attr', 'href').then((href) => {
            cy.request(href).then((res) => {
                expect(res.status).to.eq(200);
                expect(res.headers['content-type']).to.include('application/pdf');
            });
        });
        cy.screenshot('recibo-generado', { capture: 'viewport' });
    });
});
