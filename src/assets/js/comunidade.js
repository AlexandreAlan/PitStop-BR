document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('btnLocalizar');
    var filtro = document.getElementById('filtroCombustivel');
    var status = document.getElementById('statusComunidade');
    var lista = document.getElementById('listaComunidade');
    var ultimaPos = null;

    function fmtPreco(v) {
        return 'R$ ' + Number(v).toFixed(2).replace('.', ',');
    }

    function fmtFrescor(dataIso) {
        var d = new Date(dataIso + 'T00:00:00');
        if (isNaN(d.getTime())) { return ''; }
        var dias = Math.floor((Date.now() - d.getTime()) / 86400000);
        if (dias <= 0) { return 'hoje'; }
        if (dias === 1) { return 'ontem'; }
        return 'há ' + dias + ' dias';
    }

    function limpar(el) { while (el.firstChild) { el.removeChild(el.firstChild); } }

    function cardPosto(posto) {
        var card = document.createElement('div');
        card.className = 'card shadow-sm mb-2';
        var body = document.createElement('div');
        body.className = 'card-body py-2 px-3';

        var topo = document.createElement('div');
        topo.className = 'd-flex justify-content-between align-items-start mb-1';

        var nomeBox = document.createElement('div');
        var nome = document.createElement('div');
        nome.className = 'fw-semibold';
        nome.textContent = posto.nome;
        nomeBox.appendChild(nome);
        if (posto.bandeira) {
            var band = document.createElement('div');
            band.className = 'text-muted small';
            band.textContent = posto.bandeira;
            nomeBox.appendChild(band);
        }
        topo.appendChild(nomeBox);

        var dist = document.createElement('span');
        dist.className = 'badge text-bg-light';
        dist.innerHTML = '<i class="bi bi-geo-alt"></i> ';
        dist.appendChild(document.createTextNode(Number(posto.distancia_km).toFixed(1) + ' km'));
        topo.appendChild(dist);

        body.appendChild(topo);

        posto.combustiveis.forEach(function (c) {
            var linha = document.createElement('div');
            linha.className = 'd-flex justify-content-between align-items-center border-top py-1';

            var esq = document.createElement('div');
            var comb = document.createElement('span');
            comb.className = 'small';
            comb.textContent = c.combustivel;
            esq.appendChild(comb);
            var meta = document.createElement('div');
            meta.className = 'text-muted';
            meta.style.fontSize = '0.72rem';
            meta.textContent = c.reportantes + ' fontes · ' + fmtFrescor(c.atualizado_em);
            esq.appendChild(meta);
            linha.appendChild(esq);

            var preco = document.createElement('span');
            preco.className = 'fw-bold';
            preco.textContent = fmtPreco(c.preco_mediano);
            linha.appendChild(preco);

            body.appendChild(linha);
        });

        card.appendChild(body);
        return card;
    }

    function buscar(pos) {
        ultimaPos = pos;
        status.classList.remove('d-none');
        status.textContent = 'Buscando preços na sua região…';
        limpar(lista);

        var params = new URLSearchParams({
            lat: pos.coords.latitude.toFixed(6),
            lng: pos.coords.longitude.toFixed(6)
        });
        if (filtro.value) { params.set('combustivel', filtro.value); }

        fetch('api/comunidade_precos.php?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) { throw new Error(data.erro || 'Falha ao buscar.'); }
                if (!data.postos.length) {
                    status.classList.remove('d-none');
                    status.innerHTML = '<i class="bi bi-cup-hot fs-2 d-block mb-2"></i>'
                        + 'Ainda não há preços suficientes na sua região.<br>'
                        + '<span class="small">Cada posto precisa de pelo menos ' + data.min_reportantes
                        + ' pessoas reportando pra aparecer aqui. Ajude: ative a comunidade e geolocalize seus postos.</span>';
                    return;
                }
                status.classList.add('d-none');
                data.postos.forEach(function (p) { lista.appendChild(cardPosto(p)); });
            })
            .catch(function (e) {
                status.classList.remove('d-none');
                status.textContent = e.message || 'Erro ao buscar preços.';
            });
    }

    btn.addEventListener('click', function () {
        if (!('geolocation' in navigator)) {
            status.textContent = 'Seu navegador não suporta geolocalização.';
            return;
        }
        status.classList.remove('d-none');
        status.textContent = 'Obtendo sua localização…';
        navigator.geolocation.getCurrentPosition(buscar, function (err) {
            status.textContent = err.code === err.PERMISSION_DENIED
                ? 'Permissão de localização negada. Libere no navegador e tente de novo.'
                : 'Não foi possível obter sua localização.';
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
    });

    // Trocar o combustível re-filtra sem pedir a localização de novo.
    filtro.addEventListener('change', function () {
        if (ultimaPos) { buscar(ultimaPos); }
    });
});
