document.addEventListener('DOMContentLoaded', function () {
    // Troca de veículo recarrega a previsão pra o veículo escolhido.
    var seletor = document.getElementById('manutencaoVeiculo');
    if (seletor) {
        seletor.addEventListener('change', function () {
            var base = seletor.dataset.base || 'manutencao.php';
            window.location.href = base + '?veiculo=' + encodeURIComponent(seletor.value);
        });
    }
});
