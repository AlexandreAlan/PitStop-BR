<?php
declare(strict_types=1);

/**
 * Versão exibida no rodapé do app e usada pelo Service Worker pra saber
 * quando invalidar o cache. O changelog é escrito em linguagem simples —
 * é o que aparece pro usuário no aviso de atualização (não é o CHANGELOG
 * técnico do README).
 */
const APP_VERSION = '1.22.0';

const APP_CHANGELOG = [
    [
        'versao'  => '1.22.0',
        'resumo'  => 'Três novidades! (1) Retrospectiva: veja o resumo do seu ano em números (quanto gastou, km rodados, seu km/l, para onde foi o dinheiro) e compartilhe — no menu da conta. (2) Custo de Viagem: descubra quanto vai gastar de combustível numa viagem, informando a distância (ou escolhendo duas cidades) — usa o seu consumo real. (3) Previsão de Manutenção: pelo seu ritmo de uso, o app estima a data em que cada lembrete por km vai vencer e sugere os intervalos típicos de troca de óleo, filtros e mais.',
    ],
    [
        'versao'  => '1.21.0',
        'resumo'  => 'Agora o PitStop BR tem páginas públicas de preço por cidade: qualquer pessoa (mesmo sem conta) pode ver os postos mais baratos da cidade, com os preços que a comunidade reporta. É ótimo pra compartilhar com amigos e ajuda mais gente a conhecer o app. Veja em "Comunidade → Ver por cidade". Como sempre, os preços aparecem só de forma anônima e agregada.',
    ],
    [
        'versao'  => '1.20.0',
        'resumo'  => 'A Comunidade de Preços ficou mais completa: agora, ao ativar a participação, seus abastecimentos recentes já entram no mapa na hora (não precisa esperar o próximo). Você também pode confirmar o preço de um posto em 1 toque, direto na tela da Comunidade (toque no lápis ao lado do preço) — sem precisar lançar um abastecimento inteiro, e funciona até offline. E quem ajuda a comunidade ganha um novo selo: "Colaborador da Comunidade", a partir de 5 preços reportados.',
    ],
    [
        'versao'  => '1.19.0',
        'resumo'  => 'Chegou a Comunidade de Preços: veja os postos mais baratos perto de você, com preços que a própria comunidade reporta. Pra participar (é opcional), ative em Minha Conta e marque a localização dos seus postos em "Meus Postos" (estando neles) — a partir daí, o preço dos seus abastecimentos entra no mapa de forma totalmente anônima. Os preços aparecem sempre como uma média do posto e só quando várias pessoas diferentes reportaram, pra proteger a privacidade de todo mundo. Você pode sair quando quiser, e seus dados saem junto.',
    ],
    [
        'versao'  => '1.18.0',
        'resumo'  => 'Seis novidades: (1) Passaporte do Veículo — gere um link público (em Veículos) com o histórico completo do carro pra mostrar na hora de vender; (2) Compartilhar veículo — convide outra conta (ex.: cônjuge) pra registrar e ver os abastecimentos do mesmo carro; (3) Foto do comprovante — anexe a foto da nota ou da bomba em cada abastecimento ou despesa, funciona até offline; (4) Importar histórico — suba uma planilha CSV com abastecimentos antigos direto em Relatórios; (5) Postos favoritos — cadastre onde você costuma abastecer e compare o preço médio entre eles; (6) Comparação com a média — Relatórios agora mostra como seu consumo está em relação a outros veículos parecidos (sempre com dado anônimo e agregado, nunca de outra conta específica).',
    ],
    [
        'versao'  => '1.17.2',
        'resumo'  => 'Novo "Histórico de Abastecimentos" em Relatórios: uma lista direta com a data, km, litros e se foi tanque cheio de cada abastecimento — pra você ver na hora quando encheu o tanque e quando abasteceu de novo, sem precisar esperar o gráfico de consumo fechar.',
    ],
    [
        'versao'  => '1.17.1',
        'resumo'  => 'Relatórios ganharam mais uma leva de melhorias: novo card "Consumo Médio" no topo, o gráfico de pizza "Para Onde Vai o Dinheiro" mostra o total no centro, o gráfico de consumo desenha uma linha de referência com o consumo de fábrica quando disponível, e a tabela de comparação entre veículos destaca quem tem o melhor consumo e o menor custo por km.',
    ],
    [
        'versao'  => '1.17.0',
        'resumo'  => 'Política de Privacidade totalmente reescrita e mais completa, com um aviso de cookies no primeiro acesso. Minha Conta ganhou um botão pra baixar uma cópia de todos os seus dados. E dados técnicos de segurança (tentativas de login, códigos de verificação) agora são apagados automaticamente depois de cumprirem sua função, em vez de ficarem guardados pra sempre.',
    ],
    [
        'versao'  => '1.16.2',
        'resumo'  => 'Melhorias de segurança nos bastidores: sessões antigas agora são encerradas quando você troca a senha, o código de verificação de e-mail ficou mais robusto, e o convite de novos usuários ganhou limite de envio. Sem mudança visível no uso do dia a dia.',
    ],
    [
        'versao'  => '1.16.1',
        'resumo'  => 'Etanol × Gasolina ganhou um comparador de custo: além de dizer se compensa trocar, agora mostra de cara quanto custa encher a quantidade de litros que você escolher em cada combustível, lado a lado, com o mais barato destacado.',
    ],
    [
        'versao'  => '1.16.0',
        'resumo'  => 'Relatórios renovados: os gráficos de Gasto e Km Rodado agora podem ser vistos por dia, semana ou mês (não só mês como antes); novos atalhos de período (7 dias, mês passado, semana passada); novo card de Km Rodado total; Total Gasto mostra a variação em relação ao período anterior; e os gráficos ficaram mais claros, com cores acessíveis e valores formatados nas legendas.',
    ],
    [
        'versao'  => '1.15.3',
        'resumo'  => 'A "Última Média" agora mostra uma estimativa (bem sinalizada como não confirmada) mesmo sem nenhum tanque cheio no histórico, em vez de só "Aguardando" — pra quem prefere ter um número aproximado logo do que esperar o próximo abastecimento completo. As estatísticas oficiais e os alertas de consumo continuam usando só dado confirmado, sem chute nenhum.',
    ],
    [
        'versao'  => '1.15.2',
        'resumo'  => 'A "Última Média" agora explica quando não dá pra calcular ainda: se você já tem 2+ abastecimentos mas nenhum trecho fechado, aparece "Aguardando" em vez de um "Sem dados" sem explicação — assim fica claro que falta um abastecimento com o tanque cheio marcado, não que o app quebrou.',
    ],
    [
        'versao'  => '1.15.1',
        'resumo'  => 'Corrigido: o gráfico de Evolução do Consumo em Relatórios ainda podia mostrar um km/l impossível — ele tinha sua própria conta separada, que não tinha sido atualizada junto com a correção da v1.15.0. Agora usa a mesma lógica correta (respeita o tanque cheio marcado no abastecimento) em todo o app.',
    ],
    [
        'versao'  => '1.15.0',
        'resumo'  => 'Corrigido: o cálculo de km/l podia dar um número impossível (ex.: 69 km/l numa moto) quando você colocava só um complemento de combustível em vez de encher o tanque. Agora tem um checkbox "Encheu o tanque" ao registrar um abastecimento — desmarque quando for só um complemento, e o app vai somar certinho até o próximo tanque cheio pra calcular a média.',
    ],
    [
        'versao'  => '1.14.0',
        'resumo'  => 'Alertas inteligentes no painel principal: o app agora avisa sozinho quando um abastecimento foge do padrão do seu veículo — consumo bem abaixo da média (pode ser hora de revisar), preço por litro bem acima do que você costuma pagar, ou km rodado que não bate com o último registrado. Cada alerta pode ser dispensado com um toque e também chega por notificação push (se ativada). Essa versão também traz melhorias de segurança nos bastidores, sem mudança visível pro uso do dia a dia.',
    ],
    [
        'versao'  => '1.11.0',
        'resumo'  => 'Novo card "Autonomia estimada" no painel principal: combinando a capacidade do tanque do veículo com sua última média de consumo, o app estima quantos km ainda dá pra rodar com o tanque cheio. Aparece automaticamente quando você cadastra a capacidade do tanque em Veículos.',
    ],
    [
        'versao'  => '1.10.1',
        'resumo'  => 'Auditoria de segurança: corrigido um jeito de manipular o arquivo exportado em Relatórios (CSV) caso alguém colocasse um nome de veículo malicioso; adicionado limite de tentativas de login por IP (além do bloqueio por conta que já existia); fechado um jeito de descobrir se um e-mail tem conta pelo tempo de resposta da recuperação de senha; e reforçada a proteção contra adulteração dos arquivos carregados de fora (Bootstrap, ícones, gráficos) e contra ataques de downgrade de HTTPS. Sem mudança visível pro usuário.',
    ],
    [
        'versao'  => '1.10.0',
        'resumo'  => 'Quatro novidades práticas: (1) calculadora Etanol × Gasolina (menu da conta) que diz na hora qual compensa abastecer; (2) Relatórios ganharam o card "Custo por Km" e o gráfico "Para Onde Vai o Dinheiro" (combustível, manutenção e cada categoria de despesa); (3) quem tem 2+ veículos agora vê uma tabela comparando consumo, custo/km e gasto de cada um lado a lado; (4) o painel principal mostra a projeção de gasto do mês (mantendo o ritmo atual) e os Relatórios ganharam atalhos "Este mês / Últimos 30 dias / Este ano" pra não digitar as datas na mão.',
    ],
    [
        'versao'  => '1.9.0',
        'resumo'  => 'Chegou a recuperação de senha: esqueceu a senha? Peça um link por e-mail em "Esqueceu a senha?" na tela de login (o link vale por 1h e só funciona uma vez). A tela de login também ganhou a opção de lembrar seu e-mail no aparelho e um botão de olho pra mostrar/ocultar a senha digitada (também no cadastro e na redefinição).',
    ],
    [
        'versao'  => '1.8.0',
        'resumo'  => 'Nova Meta de Gasto Mensal: defina um teto de gasto por mês em Minha Conta e acompanhe o progresso com uma barra colorida no painel principal (verde até 70%, amarelo até estourar, vermelho quando passa da meta). Também corrigido um bug visual na página de instalação: a "impressão digital" (SHA-256) do APK estourava a largura da tela em vez de quebrar linha.',
    ],
    [
        'versao'  => '1.7.0',
        'resumo'  => 'Cadastro de veículo ganhou cor, placa e busca de modelo: digite algo como "Bros 160 2025" e o app preenche sozinho o tanque e o peso, usando um catálogo dos veículos mais comuns no Brasil. Relatórios agora mostram seu consumo real comparado com o de fábrica quando o veículo tem modelo vinculado.',
    ],
    [
        'versao'  => '1.6.9',
        'resumo'  => 'Removido o layout diferente de "computador" (menu lateral, colunas largas) que aparecia ao abrir no notebook/PC — agora fica exatamente igual ao celular em qualquer tamanho de tela, só centralizado.',
    ],
    [
        'versao'  => '1.6.8',
        'resumo'  => 'Correção do offline logo depois de instalar o app do zero: o cache de páginas só era recarregado na instalação (quando ainda não tinha login) ou numa atualização de versão — se você instalasse o app, logasse e fosse direto pro modo offline sem visitar cada tela na mão antes, ficava faltando página. Agora ele recarrega sozinho assim que percebe que você logou.',
    ],
    [
        'versao'  => '1.6.7',
        'resumo'  => 'Duas correções sérias do modo offline: (1) depois de cada atualização o cache antigo era apagado e ficava vazio até você visitar cada tela de novo — agora recarrega sozinho, na hora, se você já estiver logado; (2) o app confiava demais no aviso de "conectado" do celular (que engana quando tem wifi/dados sem internet de verdade) e podia travar no aviso de "reenviar formulário" — agora ele testa a conexão de verdade antes de tentar enviar.',
    ],
    [
        'versao'  => '1.6.6',
        'resumo'  => 'Correção do texto/elementos aparecendo grandes demais dentro do app instalado (mas normais no navegador): o Android tem um recurso de "aumentar a fonte sozinho pra ficar legível" que só age dentro do app, e ele estava sem essa trava.',
    ],
    [
        'versao'  => '1.6.5',
        'resumo'  => 'Correção definitiva do layout "de computador" no celular: a tentativa anterior (1.6.2) travava por "tem mouse de verdade?", mas em alguns aparelhos com caneta (S Pen, por exemplo) essa checagem dava falso positivo mesmo usando só o dedo. Agora a checagem é se a tela realmente tem toque — essa é a que nunca falha.',
    ],
    [
        'versao'  => '1.6.4',
        'resumo'  => 'Correção séria do modo offline: em alguns casos o app guardava a tela de login no lugar dos seus dados, fazendo parecer que o app "não funcionava" sem internet. Essa versão limpa o cache antigo automaticamente — feche e abra o app uma vez pra garantir.',
    ],
    [
        'versao'  => '1.6.3',
        'resumo'  => 'A partir de agora, quando sai uma correção, o app recarrega sozinho pra aplicá-la — sem precisar fechar e abrir na mão. Se você chegou a ver telas fora do padrão nas versões anteriores, feche e abra o app mais uma vez pra garantir que essa correção específica seja carregada.',
    ],
    [
        'versao'  => '1.6.2',
        'resumo'  => 'Correção do layout aparecendo como "de computador" (menu lateral, colunas largas) em alguns celulares/aplicativo instalado — o modo desktop agora só ativa com mouse de verdade, nunca em toque.',
    ],
    [
        'versao'  => '1.6.1',
        'resumo'  => 'Correção de um bug que fazia o app perder a formatação (cores, ícones e fontes) depois de logar, causado pelo modo offline novo. Se o app ainda parecer fora do padrão, feche e abra de novo — ou limpe os dados do site — pra garantir que a versão nova seja carregada.',
    ],
    [
        'versao'  => '1.6.0',
        'resumo'  => 'Agora o PitStop BR funciona sem internet: dá pra ver seus dados e registrar abastecimentos mesmo sem sinal — tudo sincroniza sozinho assim que a conexão voltar. Também deixamos as telas mais fáceis de ler no celular.',
    ],
    [
        'versao'  => '1.5.0',
        'resumo'  => 'Chegaram os Lembretes de manutenção e documentos (óleo, revisão, seguro), o controle de Despesas (IPVA, seguro, multa...) e os relatórios agora podem ser filtrados por período e exportados.',
    ],
];
