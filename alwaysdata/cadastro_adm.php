<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Cadastrar-se - ADM | DRAH</title>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body {
      margin: 0;
      font-family: Arial, sans-serif;
      background: #c1e0e0;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
    }

    .container {
      width: 90%;
      max-width: 420px;
      background: white;
      padding: 28px;
      border-radius: 14px;
      box-shadow: 0 4px 10px #003F47;
    }

    .logo {
      text-align: center;
      margin-bottom: 18px;
    }

    .logo img {
      height: 85px;
      max-width: 100%;
      object-fit: contain;
    }

    input {
      width: 100%;
      padding: 14px;
      margin: 8px 0;
      border: 2px solid #b7edea;
      border-radius: 8px;
      font-size: 16px;
      box-sizing: border-box;
    }

    input:focus {
      border-color: #00c2c7;
      outline: none;
    }

    .campo-senha {
      position: relative;
      width: 100%;
    }
    .campo-senha input {
      width: 100%;
      padding-right: 45px;
    }

    .ver-senha {
      position: absolute;
      right: 15px;
      top: 40%;
      cursor: pointer;
      color: #00171A;
      width: 20px;
      text-align: center;
    }
    .ver-senha:hover {
      color: #003F47;
    }

    button {
      width: 100%;
      padding: 14px;
      background: #00c2c7;
      color: white;
      border: none;
      border-radius: 8px;
      font-size: 17px;
      font-weight: bold;
      cursor: pointer;
      margin-top: 6px;
    }

    button:hover {
        background: #006d77;
    }

    p {
      text-align: center;
    }
    a {
      text-decoration: none;
    }

    /* RODAPÉ */
    footer {
        bottom: 15px;
        font-size: 12px;
        color: #666;
        text-align: center;
        margin-top: 25px;
        margin-bottom: 25px;
    }
    .termos-box {
    width: 100%;
    max-width: 600px;
    margin: 20px auto;
}

.termos-box h3 {
    color: #006d77;
    margin-bottom: 10px;
}

.termos-texto {
    height: 180px;
    overflow-y: auto;
    border: 2px solid #006d77;
    border-radius: 10px;
    background: #fff;
    padding: 15px;
    text-align: justify;
    line-height: 1.5;
}

.aceite {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    color: #006d77;
    font-weight: bold;
    cursor: pointer;

    flex-wrap: wrap; /* permite quebrar linha só se precisar */
}
.aceite input {
    margin: 0;
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}
  </style>
</head>

<body>
  <div class="container">
    <div class="logo">
      <img src="imagens/logo_ciano.png" alt="Devolução e Reserva de Aparelhos de Hardware"/>
    </div>

    <form action="criar_usuario.php" method="post">
      <label for="nome">Nome completo</label>
      <input type="text" id="nome" name="nome" required>

      <label for="cpf">CPF</label>
      <input type="text" id="cpf" name="cpf" placeholder="Somente números" maxlength="11" pattern="\d{11}" title="Digite os 11 números do CPF, sem pontos ou traço" inputmode="numeric" required>
      <small id="cpfAviso" style="color:#b30000; display:none; font-size:13px;">Digite um CPF válido</small>

      <script>
        document.getElementById('cpf').addEventListener('input', function(e) {
          e.target.value = e.target.value.replace(/\D/g, '').slice(0, 11);
        });
      </script>

      <label for="email">E-mail institucional</label>
      <input type="email" id="email" name="email" placeholder="seunome@iffar.edu.br" pattern="^[A-Za-z0-9._%+-]+@(iffar\.edu\.br|iffarroupilha\.edu\.br)$" title="Use um e-mail institucional: @iffar.edu.br ou @iffarroupilha.edu.br" required>
      <small id="emailAviso" style="color:#b30000; display:none; font-size:13px; margin-bottom: 10px;">O e-mail deve ser @iffar.edu.br ou @iffarroupilha.edu.br</small>

      <label for="telefone">Telefone</label>
      <input type="tel" id="telefone" name="telefone" placeholder="55987654321" pattern="\d{10,11}" maxlength="11" required>

      <label for="senha">Senha</label>
      <div class="campo-senha">
        <input type="password" id="senha" name="senha" minlength="6" pattern="(?=.*[A-Za-z])(?=.*\d).{6,}" title="A senha deve ter no mínimo 6 caracteres, incluindo letras e números" required>
        <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('senha', this)"></i>
      </div>

      <label for="confirmarSenha">Confirmar senha</label>
      <div class="campo-senha">
        <input type="password" id="confirmarSenha" name="confirmarSenha" minlength="6" placeholder="Digite a senha novamente" required>
        <i class="fa-solid fa-eye ver-senha" onclick="mostrarSenha('confirmarSenha', this)"></i>
      </div>

      <small id="senhaAviso" style="color:#b30000; display:none; font-size:13px; margin-bottom: 10px;">As senhas não coincidem</small>

      <script>
        (function() {
          var cpf = document.getElementById('cpf');
          var cpfAviso = document.getElementById('cpfAviso');
          var email = document.getElementById('email');
          var emailAviso = document.getElementById('emailAviso');
          var senha = document.getElementById('senha');
          var confirmarSenha = document.getElementById('confirmarSenha');
          var senhaAviso = document.getElementById('senhaAviso');
          var dominioRegex = /^[A-Za-z0-9._%+-]+@(?:[A-Za-z0-9-]+\.)*(iffar\.edu\.br|iffarroupilha\.edu\.br)$/i;

          function validarCPF(cpf) {
            const numeros = cpf.replace(/\D/g, '');

            if (numeros.length !== 11 || /^(\d)\1{10}$/.test(numeros)) {
              return false;
            }

            for (let t = 9; t < 11; t++) {
              let soma = 0;
              for (let c = 0; c < t; c++) {
                soma += Number(numeros[c]) * ((t + 1) - c);
              }

              const digito = (soma * 10 % 11) % 10;
              if (Number(numeros[t]) !== digito) {
                return false;
              }
            }
            return true;
          }

          function validarCampoCPF() {
            cpf.value = cpf.value.replace(/\D/g, '').slice(0, 11);
            const preenchido = cpf.value.length > 0;
            const valido = validarCPF(cpf.value);
            cpfAviso.style.display = preenchido && !valido ? 'block' : 'none';
            cpf.setCustomValidity(preenchido && !valido ? 'Digite um CPF válido.' : '');
          }

          function validarEmail() {
            const valor = email.value.trim();
            const valido = dominioRegex.test(valor);

            if (valor.length > 0 && !valido) {
              emailAviso.style.display = 'block';
              email.setCustomValidity('Use um e-mail iffar.edu.br ou iffarroupilha.edu.br');
            } else {
              emailAviso.style.display = 'none';
              email.setCustomValidity('');
            }
          }

          function validarSenhas() {
            var iguais = senha.value === confirmarSenha.value;
            senhaAviso.style.display = (confirmarSenha.value.length > 0 && !iguais) ? 'block' : 'none';
            confirmarSenha.setCustomValidity(iguais ? '' : 'As senhas não coincidem');
          }

          cpf.addEventListener('input', validarCampoCPF);
          email.addEventListener('input', validarEmail);
          email.addEventListener('blur', validarEmail);
          senha.addEventListener('input', validarSenhas);
          confirmarSenha.addEventListener('input', validarSenhas);

          // quando o usuário tenta enviar o formulário
          cpf.form.addEventListener('submit', function() {
          validarCampoCPF();
          validarEmail();
          validarSenhas();
          });
        })();
      </script>

      <div class="campo-senha">
        <label for="codigoadm">Código de Validação (Administrador)</label>
        <input type="text" id="codigoadm" name="codigoadm" required>
        <i class="fa-solid fa-eye ver-senha" style="top: 50%;" onclick="mostrarSenha('codigoadm', this)"></i>
      </div>

      <script>
        function mostrarSenha(id, icone) {
          const campo = document.getElementById(id);

          if (campo.type === "password") {
            campo.type = "text";
            icone.classList.replace("fa-eye", "fa-eye-slash");
          } else {
            campo.type = "password";
            icone.classList.replace("fa-eye-slash", "fa-eye");
          }
        }
      </script>

      <div class="termos-box">
        <h3>Termos de Uso e Responsabilidade</h3>

        <div class="termos-texto">
          <p>
            Ao realizar o cadastro e utilizar o sistema de devolução e reserva de aparelhos de hardware,
            desenvolvido pela equipe 2MB, o usuário declara estar ciente e concorda com os seguintes termos:
          </p>

          <p><strong>Uso adequado dos componentes</strong></p>
          <p>
            Os materiais disponibilizados devem ser utilizados exclusivamente para fins educacionais,
            acadêmicos ou previamente declarados e autorizados pelo administrador responsável.
          </p>

          <p><strong>Responsabilidade pela conservação</strong></p>
          <p>
            O usuário se compromete a zelar pela integridade dos componentes retirados,
            mantendo-os em bom estado de uso durante todo o período em que estiver sob sua responsabilidade.
          </p>

          <p><strong>Prazo de devolução</strong></p>
          <p>
            Os itens reservados devem ser devolvidos dentro do prazo estabelecido no momento do pedido da reserva.
            O não cumprimento do prazo poderá resultar em penalidades definidas pela administração do sistema.
          </p>

          <p><strong>Perda, dano ou extravio</strong></p>
          <p>
            Em caso de dano, perda ou extravio de qualquer componente, o usuário deverá comunicar os responsáveis
            e poderá ser obrigado a reparar o dano, substituir o item, arcar com os custos correspondentes
            ou alguma outra penalidade estabelecida pelo administrador responsável.
          </p>

          <p><strong>Proibição de empréstimo a terceiros</strong></p>
          <p>
            Os componentes são de uso individual e intransferível. É proibido repassar, emprestar ou ceder os itens
            a terceiros sem autorização. Caso realize essa ação, fica sob responsabilidade do usuário que reservou
            os componentes arcar com os possíveis danos e prejuízos.
          </p>

          <p><strong>Penalidades</strong></p>
          <p>
            O descumprimento de qualquer um dos termos poderá resultar na suspensão ou bloqueio do acesso ao sistema,
            além de outras medidas administrativas cabíveis definidas pelo administrador responsável.
          </p>

          <p><strong>Aceite dos termos</strong></p>
          <p>
            Ao marcar a opção de aceite no momento do cadastro, o usuário confirma que leu,
            compreendeu e concorda integralmente com este Termo de Responsabilidade.
          </p>
        </div>

        <label class="aceite">
          <input type="checkbox" name="aceitou_termos" required>
          Li e concordo com os Termos de Responsabilidade
        </label>
      </div>

      <input type="hidden" name="tipo_cadastro" value="adm">
      <button type="submit" class="btn">Finalizar Cadastro</button>
    </form>
    
    <?php if (!empty($erro)) { ?>
      <div class="erro">
        <?= $erro ?>
      </div>
    <?php } ?>

    <p>Já tem uma conta? <a href="login.php"><b>Faça o Login</b></a></p>
    <p>É usuário padrão? <a href="cadastro.php"><b>Cadastre-se como Usuário</b></a></p>
    <footer>Feito pela Equipe 2MB — DRAH | Devolução e Reserva de Aparelhos de Hardware (2026)</footer>
  </div>
</body>
</html>