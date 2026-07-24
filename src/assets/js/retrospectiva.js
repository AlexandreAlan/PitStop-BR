document.addEventListener('DOMContentLoaded', function () {
    // Troca de ano recarrega a página com ?ano=.
    var seletor = document.getElementById('anoRetrospectiva');
    if (seletor) {
        seletor.addEventListener('change', function () {
            window.location.search = '?ano=' + encodeURIComponent(seletor.value);
        });
    }

    // Compartilhar: usa a Web Share API nativa quando disponível (celular),
    // senão copia o texto pra área de transferência.
    var btn = document.getElementById('btnCompartilharRetro');
    if (btn) {
        btn.addEventListener('click', async function () {
            var texto = btn.dataset.texto || '';
            var dados = { title: 'Retrospectiva PitStop', text: texto, url: window.location.origin };
            if (navigator.share) {
                try { await navigator.share(dados); } catch (e) { /* usuário cancelou */ }
                return;
            }
            try {
                await navigator.clipboard.writeText(texto + ' ' + window.location.origin);
                var original = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copiado!';
                setTimeout(function () { btn.innerHTML = original; }, 2000);
            } catch (e) {
                alert(texto);
            }
        });
    }
});
