'use strict';

const formEdicao = document.querySelector('#form-edicao-produto');
const situacaoEdicao = document.querySelector('#situacao-edicao');
const botaoSalvar = formEdicao.querySelector('button[type="submit"]');
const seletorFracionamento = formEdicao.elements.fracionamento_habilitado;
const camposFracionados = document.querySelector('#unidades-fracionadas');
const campoFatorMl = formEdicao.elements.fator_ml;
const campoFatorDose = formEdicao.elements.fator_dose;
const idProdutoEdicao = new URLSearchParams(location.search).get('id') ?? '';
const urlConsultaEdicao = new URL('api-editar-produto.php', location.href);
urlConsultaEdicao.searchParams.set('id', idProdutoEdicao);
const urlProcessamentoEdicao = new URL(formEdicao.action, location.href);
urlProcessamentoEdicao.searchParams.set('id', idProdutoEdicao);

async function consultarEdicao(url, opcoes) {
    const resposta = await fetch(url, opcoes);
    const dados = await resposta.json();
    if (!resposta.ok) {
        throw new Error(dados.erro ?? 'Não foi possível acessar o produto.');
    }
    return dados;
}

async function carregarEdicao() {
    try {
        const dados = await consultarEdicao(urlConsultaEdicao);
        formEdicao.elements.token.value = dados.token;
        for (const nome of ['nome', 'codigo_barras', 'estoque_minimo']) {
            formEdicao.elements[nome].value = dados.produto[nome];
        }
        seletorFracionamento.value = String(Number(dados.produto.fracionamento_habilitado));
        campoFatorMl.value = dados.produto.fator_ml ?? '';
        campoFatorDose.value = dados.produto.fator_dose ?? '';
        atualizarCamposFracionamento();
        for (const categoria of dados.categorias) {
            formEdicao.elements.categoria_id.add(new Option(categoria.nome, categoria.id));
        }
        formEdicao.elements.categoria_id.value = dados.produto.categoria_id;

        const fornecedores = document.querySelector('#fornecedores-edicao');
        const selecionados = new Set(dados.fornecedores_ids.map(String));
        if (dados.fornecedores.length === 0) {
            fornecedores.textContent = 'Nenhum fornecedor cadastrado.';
        }
        for (const fornecedor of dados.fornecedores) {
            const rotulo = document.createElement('label');
            rotulo.className = 'form-check d-block';
            const opcao = document.createElement('input');
            opcao.className = 'form-check-input';
            opcao.type = 'checkbox';
            opcao.name = 'fornecedores[]';
            opcao.value = fornecedor.id;
            opcao.checked = selecionados.has(String(fornecedor.id));
            rotulo.append(opcao, fornecedor.nome);
            fornecedores.append(rotulo);
        }
        formEdicao.hidden = false;
        situacaoEdicao.textContent = '';
    } catch (erro) {
        situacaoEdicao.className = 'text-danger';
        situacaoEdicao.textContent = erro instanceof SyntaxError ? 'Não foi possível carregar o produto.' : erro.message;
    }
}

function atualizarCamposFracionamento() {
    const habilitado = seletorFracionamento.value === '1';
    camposFracionados.hidden = !habilitado;
    campoFatorMl.disabled = !habilitado;
    campoFatorDose.disabled = !habilitado;
    const nenhumFatorInformado = campoFatorMl.value === '' && campoFatorDose.value === '';
    campoFatorMl.required = habilitado && nenhumFatorInformado;
    campoFatorDose.required = habilitado && nenhumFatorInformado;
}

seletorFracionamento.addEventListener('change', atualizarCamposFracionamento);
campoFatorMl.addEventListener('input', atualizarCamposFracionamento);
campoFatorDose.addEventListener('input', atualizarCamposFracionamento);

formEdicao.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    botaoSalvar.disabled = true;
    situacaoEdicao.className = '';
    situacaoEdicao.textContent = 'Salvando alterações…';
    try {
        const dados = await consultarEdicao(urlProcessamentoEdicao, {
            method: 'POST',
            body: new FormData(formEdicao)
        });
        situacaoEdicao.className = 'text-success';
        situacaoEdicao.textContent = dados.mensagem;
    } catch (erro) {
        situacaoEdicao.className = 'text-danger';
        situacaoEdicao.textContent = erro instanceof SyntaxError ? 'Não foi possível salvar o produto.' : erro.message;
    } finally {
        botaoSalvar.disabled = false;
    }
});

carregarEdicao();
