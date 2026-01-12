document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('upload-form');
    const loader = document.getElementById('loader');
    const resultsDiv = document.getElementById('results');
    const fileInput = document.getElementById('archivo');
    const fileLabel = document.querySelector('.file-label');

    // Actualizar el label del input del archivo para mostrar el nombre del archivo seleccionado
    fileInput.addEventListener('change', () => {
        if (fileInput.files.length > 0) {
            fileLabel.textContent = fileInput.files[0].name;
        } else {
            fileLabel.textContent = 'Seleccionar archivo';
        }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        if (fileInput.files.length === 0) {
            alert('Por favor, seleccione un archivo antes de procesar.');
            return;
        }

        const formData = new FormData();
        formData.append('archivo', fileInput.files[0]);

        // Ocultar resultados anteriores y mostrar el loader
        resultsDiv.classList.add('hidden');
        resultsDiv.innerHTML = '';
        loader.classList.remove('hidden');

        try {
            const response = await fetch('index.php', {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`Error del servidor: ${response.statusText}`);
            }

            const result = await response.json();

            // Ocultar el loader y mostrar los resultados
            loader.classList.add('hidden');
            resultsDiv.classList.remove('hidden');

            if (result.success) {
                handleSuccess(result);
            } else {
                handleError(result.error || 'Ocurrió un error desconocido.');
            }

        } catch (error) {
            loader.classList.add('hidden');
            resultsDiv.classList.remove('hidden');
            handleError(`No se pudo conectar con el servidor. Detalles: ${error.message}`);
        }
    });

    function handleSuccess(result) {
        let html = '';

        if (result.legajos_faltantes && result.legajos_faltantes.length > 0) {
            html += '<h3>Proceso completado con advertencias</h3>';
            html += '<p>Falta el DNI de los siguientes legajos:</p>';
            html += `<pre>${result.legajos_faltantes.join('\n')}</pre>`;
            html += `<a href="${result.download_url}" class="btn btn-secondary">Descargar de todos modos</a>`;
        } else {
            html += '<h3>¡Proceso completado con éxito!</h3>';
            html += '<p>Su archivo ha sido convertido y está listo para descargar.</p>';
            html += `<a href="${result.download_url}" class="btn">Descargar Archivo</a>`;
        }

        resultsDiv.innerHTML = html;
    }

    function handleError(message) {
        resultsDiv.innerHTML = `
            <div class="error">
                <h3>Error en el procesamiento</h3>
                <p>${message}</p>
            </div>
        `;
    }
});