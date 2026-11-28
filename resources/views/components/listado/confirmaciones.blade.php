{{-- Confirmación de los formularios .js-confirm-form con AppAlert. Los textos (y los nombres que incluyan) se leen de
     atributos data-confirm-*, escapados por Blade; nunca se escriben dentro de este script. Se imprime una sola vez. --}}
@once
    <script>
        document.querySelectorAll('form.js-confirm-form').forEach(form => {
            form.addEventListener('submit', async event => {
                event.preventDefault();
                let message = form.dataset.confirmText;
                form.querySelectorAll('select[data-placeholder]').forEach(select => {
                    const selected = select.options[select.selectedIndex];
                    message = message.replace(select.dataset.placeholder, selected?.text ?? '');
                });
                const confirmed = window.AppAlert?.confirmAction
                    ? (await window.AppAlert.confirmAction({
                        title: form.dataset.confirmTitle,
                        text: message,
                        confirmText: form.dataset.confirmButton,
                        danger: form.dataset.confirmDanger === '1'
                    })).isConfirmed
                    : window.confirm(form.dataset.confirmTitle + '\n' + message);
                if (confirmed) form.submit();
            });
        });
    </script>
@endonce
