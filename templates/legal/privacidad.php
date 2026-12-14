<?php
$pageTitle = 'Política de Privacidad';
require_once __DIR__ . '/../partials/legal_header.php';
?>

<main class="legal-main">
    <article class="legal-container">
        <h1 class="legal-title">Política de Privacidad</h1>
        <span class="legal-updated">Última actualización: 11 de diciembre de 2026</span>

        <section class="legal-section">
            <h2>1. Responsable del tratamiento</h2>
            <p>
                El responsable del tratamiento de los datos personales recogidos a través de este portal es
                <strong>Distribuciones La Gran Cacharrería</strong>, representada por <strong>Eduardo Pérez Ortiz</strong>,
                con NIT/CC <strong>91.211.836</strong>.
            </p>
            <p>
                <strong>Dirección:</strong> Vía corredor Río Frio, Calle 210 #9-731, Parque Industrial Río Frio,
                Bodega 10, Floridablanca, Colombia.
            </p>
            <p>
                <strong>Correo de contacto:</strong>
                <a href="mailto:softwarelagrancacharreria@gmail.com">softwarelagrancacharreria@gmail.com</a>.
            </p>
        </section>

        <section class="legal-section">
            <h2>2. Datos personales que tratamos</h2>
            <p>Según el trámite y los permisos del usuario, podemos tratar:</p>
            <ul>
                <li>Nombres y apellidos, tipo y número de documento de identidad.</li>
                <li>Correo electrónico personal y corporativo, teléfono de contacto.</li>
                <li>Dirección de residencia y datos de contacto de familiares o beneficiarios.</li>
                <li>Información laboral y administrativa: cargo, área, contrato, jefe inmediato, afiliaciones, datos de nómina y salario.</li>
                <li>Documentos soporte de afiliaciones (EPS, ARL, fondo de pensiones, caja de compensación).</li>
                <li>Datos de perfil, como fecha de nacimiento, estado civil y fotografía, cuando se suministren.</li>
                <li>Solicitudes de permisos, vacaciones e incapacidades, y sus evidencias de soporte.</li>
                <li>Quejas, sugerencias, reportes y evidencias del programa de Seguridad y Salud en el Trabajo (SST).</li>
                <li>Datos técnicos necesarios para autenticación, seguridad y auditoría, como identificadores de sesión, registros de actividad y datos de conexión incluidos en registros del servidor.</li>
            </ul>
            <p>
                Los datos relativos a la salud son sensibles. No se deben cargar historias clínicas completas si no
                son necesarias para el trámite; las evidencias deben limitarse a la información estrictamente
                requerida. Cuando se soliciten datos sensibles, se informará su carácter y finalidad, y la respuesta
                será facultativa salvo que exista una excepción legal aplicable.
            </p>
        </section>

        <section class="legal-section">
            <h2>3. Finalidad del tratamiento</h2>
            <p>Utilizamos los datos personales para las siguientes finalidades:</p>
            <ul>
                <li>Gestionar la activación de cuentas, autenticación y recuperación de acceso al portal.</li>
                <li>Administrar solicitudes de permisos, vacaciones e incapacidades.</li>
                <li>Notificar al jefe inmediato y al área de Recursos Humanos sobre solicitudes pendientes.</li>
                <li>Gestionar información de empleados, contratos, afiliaciones, nómina, comunicados y documentos laborales.</li>
                <li>Atender quejas y sugerencias del programa SST.</li>
                <li>Autenticar usuarios, prevenir accesos no autorizados, mantener la seguridad, atender solicitudes y cumplir obligaciones legales laborales, contables y administrativas.</li>
            </ul>
        </section>

        <section class="legal-section">
            <h2>4. Base legal</h2>
            <p>
                El tratamiento se rige por la Ley 1581 de 2012 y su reglamentación, compilada principalmente en el
                Decreto 1074 de 2015. La relación laboral y las obligaciones legales determinan algunas finalidades,
                pero no constituyen por sí solas una excepción general a la autorización. Cuando la ley lo exige,
                se obtiene autorización previa e informada. El tratamiento de datos sensibles se limita a los casos
                permitidos por la ley y requiere las garantías y autorizaciones que correspondan; no se condicionará
                un trámite a entregar datos sensibles cuando la respuesta deba ser facultativa.
            </p>
        </section>

        <section class="legal-section">
            <h2>5. Almacenamiento y seguridad</h2>
            <p>
                Los datos se almacenan en la base de datos del portal y los archivos se conservan en almacenamiento
                local o en el servicio privado Cloudflare R2, según la configuración activa. El portal utiliza
                controles de acceso y entrega de archivos autenticada. La empresa debe verificar que la configuración
                de producción, las condiciones de sus proveedores y las medidas contractuales y de seguridad
                aplicables correspondan a estas finalidades.
            </p>
            <p>
                Entre las medidas del portal se encuentran autenticación, permisos por rol y módulo, tokens CSRF,
                cookies de sesión con atributos de seguridad, registros de auditoría y expiración de sesiones por
                inactividad. Ninguna medida elimina por completo los riesgos inherentes a los servicios digitales.
            </p>
        </section>

        <section class="legal-section">
            <h2>6. Comunicaciones por correo electrónico</h2>
            <p>
                El portal puede enviar correos transaccionales para verificación de cuenta, recuperación de
                contraseña y notificaciones de trámites. Según la configuración, el envío puede utilizar Brevo,
                Resend o MailerSend. Estos proveedores reciben los datos necesarios para entregar el mensaje,
                incluidos el destinatario y su contenido.
            </p>
        </section>

        <section class="legal-section">
            <h2>7. Compartir datos con terceros</h2>
            <p>
                Para operar el portal, algunos datos pueden ser comunicados a proveedores que prestan servicios
                tecnológicos por cuenta de la empresa: Cloudflare (almacenamiento R2 y verificación anti-bot
                Turnstile, cuando estén habilitados) y los proveedores de correo indicados anteriormente. Solo
                deben tratar la información necesaria para prestar esos servicios y conforme a las instrucciones y
                garantías aplicables. No se venden datos personales ni se autorizan usos ajenos a las finalidades
                informadas. Cuando corresponda, la empresa debe cumplir las reglas sobre transmisión o transferencia
                internacional de datos.
            </p>
        </section>

        <section class="legal-section">
            <h2>8. Uso de cookies</h2>
            <p>
                El portal utiliza cookies de sesión y seguridad necesarias para iniciar sesión y proteger formularios.
                En la pantalla de acceso se puede aceptar o rechazar la opción «Recordarme»: si se acepta y se activa
                esa opción, se almacena una cookie funcional que puede mantener la sesión hasta 30 días. La elección
                se guarda en el navegador; el portal no usa cookies de analítica o publicidad según la implementación
                revisada.
            </p>
        </section>

        <section class="legal-section">
            <h2>9. Uso de inteligencia artificial</h2>
            <p>
                El proyecto fue desarrollado con asistencia de herramientas de inteligencia artificial, como apoyo
                en tareas de programación. En la versión revisada, el portal no ofrece funciones de inteligencia
                artificial para evaluar colaboradores ni decidir solicitudes. Las decisiones sobre trámites laborales
                corresponden al personal autorizado. La asistencia de IA en el desarrollo no sustituye la revisión
                humana ni modifica las responsabilidades de la empresa como responsable del tratamiento.
            </p>
        </section>

        <section class="legal-section">
            <h2>10. Derechos de los titulares</h2>
            <p>
                Conforme a la Ley 1581 de 2012, usted puede conocer, actualizar y rectificar sus datos; solicitar
                prueba de la autorización cuando sea exigible; conocer el uso dado a sus datos; presentar consultas
                o reclamos; solicitar la supresión o revocar la autorización cuando sea procedente, y acudir ante la
                Superintendencia de Industria y Comercio una vez agotado el trámite ante el responsable.
            </p>
            <p>
                Envíe la solicitud a
                <a href="mailto:softwarelagrancacharreria@gmail.com">softwarelagrancacharreria@gmail.com</a>, indicando su
                nombre e identificación, el derecho que ejerce, los hechos y los datos de contacto para responder.
                Las consultas se atenderán dentro de diez (10) días hábiles, prorrogables hasta por cinco (5) días
                hábiles adicionales. Los reclamos se atenderán dentro de quince (15) días hábiles, prorrogables hasta
                por ocho (8) días hábiles adicionales, conforme a la ley. Si la solicitud está incompleta o no puede
                resolverse en el plazo inicial, se aplicará el procedimiento legal correspondiente.
            </p>
        </section>

        <section class="legal-section">
            <h2>11. Vigencia y conservación</h2>
            <p>
                Los datos se conservarán durante el tiempo necesario para las finalidades informadas y los plazos
                legales de conservación laboral, contable, tributaria y de archivo que resulten aplicables. Al
                finalizar esos plazos, se suprimirán o se anonimizarán cuando sea procedente, salvo que deban
                conservarse por una obligación legal o para atender reclamaciones.
            </p>
        </section>

        <section class="legal-section">
            <h2>12. Modificaciones</h2>
            <p>
                Esta política puede actualizarse en cualquier momento. Cualquier cambio significativo será informado
                a los usuarios a través del portal o por los canales institucionales habilitados.
            </p>
        </section>
    </article>
</main>

<footer class="legal-footer">
    <div class="legal-footer__inner">
        <?php require_once __DIR__ . '/../partials/legal_footer_links.php'; ?>
        <p class="legal-footer__copy">© 2026 - <?php echo date('Y'); ?> Distribuciones La Gran Cacharrería. Todos los derechos reservados.</p>
    </div>
</footer>

<script src="/assets/js/theme.js?v=<?php echo filemtime(__DIR__ . '/../../assets/js/theme.js'); ?>"></script>
</body>
</html>
