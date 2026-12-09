'use strict';

const formularioCategoria = document.querySelector('#form-categoria');
const campoNomeCategoria = formularioCategoria.elements.nome;
const erroNomeCategoria = document.querySelector('#nome-erro');
const situacaoCategoria = document.querySelector('#situacao-categoria');
const botaoCadastrarCategoria = formularioCategoria.querySelector('button[type="submit"]');

function limparErroNomeCategoria() {
    campoNomeCategoria.classList.remove('is-invalid');
    campoNomeCategoria.removeAttribute('aria-invalid');
    campoNomeCategoria.removeAttribute('aria-describedby');
    erroNomeCategoria.textContent = '';
}

campoNomeCategoria.addEventListener('input', limparErroNomeCategoria);

formularioCategoria.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    limparErroNomeCategoria();
    situacaoCategoria.hidden = true;
    botaoCadastrarCategoria.disabled = true;
    try {
        const resposta = await fetch(formularioCategoria.action, {
            method: 'POST',
            body: new FormData(formularioCategoria)
        });
        const dados = await resposta.json();
        if (dados.erro_nome) {
            erroNomeCategoria.textContent = dados.erro_nome;
            campoNomeCategoria.classList.add('is-invalid');
            campoNomeCategoria.setAttribute('aria-invalid', 'true');
            campoNomeCategoria.setAttribute('aria-describedby', 'nome-erro');
            campoNomeCategoria.focus();
            return;
        }
        if (!resposta.ok) {
            situacaoCategoria.className = 'alert alert-danger';
            situacaoCategoria.textContent = dados.erro;
        } else {
            formularioCategoria.reset();
            situacaoCategoria.className = 'alert alert-success';
            situacaoCategoria.textContent = dados.mensagem;
        }
        situacaoCategoria.hidden = false;
    } catch {
        situacaoCategoria.className = 'alert alert-danger';
        situacaoCategoria.textContent = 'Não foi possível cadastrar a categoria. Tente novamente.';
        situacaoCategoria.hidden = false;
    } finally {
        botaoCadastrarCategoria.disabled = false;
    }
});
