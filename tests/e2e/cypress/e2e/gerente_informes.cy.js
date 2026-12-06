// Flujo: Gerente → login → informe de pagos con filtros → exportar Excel (se lee el archivo) → ver actas.
describe('Gerente: informes y actas', () => {
    it('inicia sesión como gerente y ve el menú de su rol', () => {
        cy.loginUi('manager@e2e.test');
        cy.location('pathname').should('eq', '/dashboard');
        cy.assertRendered();
        cy.contains('aside a', 'Informes');
        cy.contains('aside a', 'Actas');
        cy.contains('aside a', 'Afiliados').should('not.exist');
    });

    it('filtra el informe de pagos y exporta a Excel', () => {
        cy.loginAs('manager');
        cy.visit('/reports?tab=payments');
        cy.assertRendered();
        cy.contains('Pagos');

        const hoy = new Date().toLocaleDateString('en-CA', { timeZone: 'America/La_Paz' });
        cy.get('#r-from').type('2020-01-01');
        cy.get('#r-to').type(hoy);
        cy.get('#r-status').select('realizado');
        cy.contains('button', 'Aplicar').click();
        cy.location('search').should('include', 'status=realizado');
        cy.contains('Aporte mensual E2E');
        cy.screenshot('informe-pagos-filtrado', { capture: 'viewport' });

        // Exportación: el enlace descarga el .xlsx con los mismos filtros.
        cy.task('deleteDownloads', null, { log: false });
        cy.contains('a', 'Exportar a Excel').should('have.attr', 'href').then((href) => {
            expect(href).to.include('/reports/payments/export');
            expect(href).to.include('status=realizado');
        });
        cy.contains('a', 'Exportar a Excel').invoke('removeAttr', 'target').click();
        cy.get('body').then(() => {
            const dir = Cypress.config('downloadsFolder');
            cy.task('findDownload', '.xlsx', { timeout: 20000 }).then((name) => {
                expect(name, 'archivo .xlsx descargado').to.be.a('string');
                const path = `${dir}/${name}`;
                cy.readFile(path, 'binary', { timeout: 15000 }).should((bin) => {
                    expect(bin.length, 'tamaño del archivo').to.be.greaterThan(1000);
                    expect(bin.startsWith('PK'), 'cabecera ZIP/XLSX').to.eq(true);
                });
                cy.task('xlsxText', path).then((x) => {
                    expect(x.strings).to.include('Aporte mensual E2E');
                    expect(x.strings).to.include('Quispe');
                });
            });
        });
    });

    it('ve el listado de actas', () => {
        cy.loginAs('manager');
        cy.visit('/dashboard');
        cy.contains('aside a', 'Actas').click();
        cy.location('pathname').should('eq', '/minutes');
        cy.contains('h1', 'Actas');
        cy.assertRendered();
        cy.contains('Acta E2E base');
        cy.screenshot('actas-listado', { capture: 'viewport' });
    });
});
