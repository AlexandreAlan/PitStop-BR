document.addEventListener('DOMContentLoaded', function () {
    var raiz = document.getElementById('viagemDados');
    if (!raiz) { return; }

    var veiculos = JSON.parse(raiz.dataset.veiculos || '[]');
    var cidades = JSON.parse(raiz.dataset.cidades || '[]');
    var precoPadrao = raiz.dataset.preco || '';

    var elVeiculo = document.getElementById('viagemVeiculo');
    var elDistancia = document.getElementById('viagemDistancia');
    var elConsumo = document.getElementById('viagemConsumo');
    var elPreco = document.getElementById('viagemPreco');
    var elUsarCidades = document.getElementById('viagemUsarCidades');
    var elBlocoCidades = document.getElementById('viagemCidades');
    var elOrigem = document.getElementById('viagemOrigem');
    var elDestino = document.getElementById('viagemDestino');
    var elLitros = document.getElementById('viagemLitros');
    var elCusto = document.getElementById('viagemCusto');
    var elTanques = document.getElementById('viagemTanques');

    function num(v) {
        var n = parseFloat(String(v).replace(',', '.'));
        return isFinite(n) ? n : null;
    }

    function fmtNum(v, casas) {
        return v.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    // Distância em km entre duas coordenadas (Haversine).
    function distanciaKm(la1, lo1, la2, lo2) {
        var r = 6371, toRad = function (g) { return g * Math.PI / 180; };
        var dLa = toRad(la2 - la1), dLo = toRad(lo2 - lo1);
        var a = Math.sin(dLa / 2) * Math.sin(dLa / 2)
            + Math.cos(toRad(la1)) * Math.cos(toRad(la2)) * Math.sin(dLo / 2) * Math.sin(dLo / 2);
        return r * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function tanqueDoVeiculoSelecionado() {
        if (!elVeiculo) { return null; }
        var v = veiculos.find(function (x) { return String(x.id) === elVeiculo.value; });
        return v ? v.tanque : null;
    }

    function calcular() {
        var dist = num(elDistancia.value);
        var consumo = num(elConsumo.value);
        var preco = num(elPreco.value);
        if (!dist || !consumo || consumo <= 0) {
            elLitros.textContent = '—';
            elCusto.textContent = '—';
            elTanques.classList.add('d-none');
            return;
        }
        var litros = dist / consumo;
        elLitros.textContent = fmtNum(litros, 1) + ' L';
        elCusto.textContent = preco ? 'R$ ' + fmtNum(litros * preco, 2) : '—';

        var tanque = tanqueDoVeiculoSelecionado();
        if (tanque && tanque > 0) {
            elTanques.textContent = '≈ ' + fmtNum(litros / tanque, 1) + ' tanque(s) cheio(s)';
            elTanques.classList.remove('d-none');
        } else {
            elTanques.classList.add('d-none');
        }
    }

    function aplicarVeiculo() {
        if (!elVeiculo) { return; }
        var v = veiculos.find(function (x) { return String(x.id) === elVeiculo.value; });
        if (v && v.consumo) { elConsumo.value = String(v.consumo).replace('.', ','); }
        calcular();
    }

    // Popula os selects de cidade.
    cidades.forEach(function (c, i) {
        var label = c.nome + ' - ' + c.uf;
        var o1 = new Option(label, i), o2 = new Option(label, i);
        elOrigem.appendChild(o1); elDestino.appendChild(o2);
    });
    if (cidades.length > 1) { elDestino.selectedIndex = 1; }

    function calcularDistanciaCidades() {
        var o = cidades[parseInt(elOrigem.value, 10)];
        var d = cidades[parseInt(elDestino.value, 10)];
        if (o && d) {
            var km = distanciaKm(parseFloat(o.lat), parseFloat(o.lng), parseFloat(d.lat), parseFloat(d.lng));
            elDistancia.value = Math.round(km);
            calcular();
        }
    }

    elUsarCidades.addEventListener('change', function () {
        if (elUsarCidades.checked) {
            elBlocoCidades.classList.remove('d-none');
            elDistancia.readOnly = true;
            calcularDistanciaCidades();
        } else {
            elBlocoCidades.classList.add('d-none');
            elDistancia.readOnly = false;
        }
    });
    elOrigem.addEventListener('change', calcularDistanciaCidades);
    elDestino.addEventListener('change', calcularDistanciaCidades);

    [elDistancia, elConsumo, elPreco].forEach(function (el) { el.addEventListener('input', calcular); });
    if (elVeiculo) { elVeiculo.addEventListener('change', aplicarVeiculo); }

    // Valores iniciais.
    if (precoPadrao) { elPreco.value = String(precoPadrao).replace('.', ','); }
    aplicarVeiculo();
});
