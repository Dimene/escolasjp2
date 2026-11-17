 <li class="nav-item has-treeview">
      <a href="#" class="nav-link">
        <i class="nav-icon fas fa-cog"></i>
        <p>
          Configurações
          <i class="right fas fa-angle-left"></i>
        </p>
      </a>
      <ul class="nav nav-treeview">
        <li class="nav-item"><a href="/usuarios" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Usuários e Permissões</p></a></li>
        <li class="nav-item"><a href="/escola" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Dados da Escola</p></a></li>
        <li class="nav-item"><a href="/backup" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Backup / Restauração</p></a></li>
        <li class="nav-item"><a href="/integracoes" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Integrações (SMS, WhatsApp)</p></a></li>
        <li class="nav-item"><a href="{{ route('whatsapp.index') }}" class="nav-link"><i class="fab fa-whatsapp nav-icon"></i><p>Enviar WhatsApp</p></a></li>
      </ul>
    </li>
