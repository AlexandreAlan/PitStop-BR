document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.form-excluir-posto').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!confirm('Excluir este posto? Os registros já feitos com ele continuam, só ficam sem posto vinculado.')) {
                event.preventDefault();
            }
        });
    });

    // Geolocalizar um posto: usa a localização do aparelho (estando no posto)
    // pra ligar o posto pessoal ao estabelecimento canônico da comunidade.
    // A coordenada nunca sai daqui sem ação explícita do usuário no botão.
    var formGeo = document.getElementById('form-geolocalizar');
    document.querySelectorAll('.btn-geolocalizar-posto').forEach(function (botao) {
        botao.addEventListener('click', function () {
            if (!('geolocation' in navigator)) {
                alert('Seu navegador não suporta geolocalização.');
                return;
            }
            if (!confirm('Usar sua localização ATUAL como a deste posto? Faça isso estando no posto, pra o mapa da comunidade ficar preciso.')) {
                return;
            }

            var iconeOriginal = botao.innerHTML;
            botao.disabled = true;
            botao.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    formGeo.querySelector('input[name="id"]').value = botao.dataset.id;
                    formGeo.querySelector('input[name="lat"]').value = pos.coords.latitude.toFixed(6);
                    formGeo.querySelector('input[name="lng"]').value = pos.coords.longitude.toFixed(6);
                    formGeo.submit();
                },
                function (err) {
                    botao.disabled = false;
                    botao.innerHTML = iconeOriginal;
                    var msg = 'Não foi possível obter sua localização.';
                    if (err.code === err.PERMISSION_DENIED) {
                        msg = 'Permissão de localização negada. Libere no navegador e tente de novo.';
                    }
                    alert(msg);
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        });
    });
});
