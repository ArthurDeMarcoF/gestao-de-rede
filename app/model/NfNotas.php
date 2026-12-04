<?php

class NfNotas extends TRecord
{
    const TABLENAME  = 'nf_notas';
    const PRIMARYKEY = 'id';
    const IDPOLICY   =  'serial'; // {max, serial}

    const CREATEDAT  = 'data_criacao';
    const UPDATEDAT  = 'data_alteracao';

    private NfCooperados $nf_cooperados;
    private NfNotasStatus $nf_notas_status;
    private SystemUsers $system_users;

    

    /**
     * Constructor method
     */
    public function __construct($id = NULL, $callObjectLoad = TRUE)
    {
        parent::__construct($id, $callObjectLoad);
        parent::addAttribute('data_criacao');
        parent::addAttribute('data_alteracao');
        parent::addAttribute('nf_cooperados_id');
        parent::addAttribute('nf_notas_status_id');
        parent::addAttribute('nf_nota_substituida_id');
        parent::addAttribute('uuid_portal');
        parent::addAttribute('protocolo_portal');
        parent::addAttribute('numero_nf');
        parent::addAttribute('path_arquivo');
        parent::addAttribute('hash_sha256');
        parent::addAttribute('tamanho_bytes');
        parent::addAttribute('data_envio');
        parent::addAttribute('data_recebimento');
        parent::addAttribute('data_confirmacao_portal');
        parent::addAttribute('data_validacao');
        parent::addAttribute('observacao');
        parent::addAttribute('system_users_id');
            
    }

    /**
     * Method set_nf_cooperados
     * Sample of usage: $var->nf_cooperados = $object;
     * @param $object Instance of NfCooperados
     */
    public function set_nf_cooperados(NfCooperados $object)
    {
        $this->nf_cooperados = $object;
        $this->nf_cooperados_id = $object->id;
    }

    /**
     * Method get_nf_cooperados
     * Sample of usage: $var->nf_cooperados->attribute;
     * @returns NfCooperados instance
     */
    public function get_nf_cooperados()
    {
    
        // loads the associated object
        if (empty($this->nf_cooperados))
            $this->nf_cooperados = new NfCooperados($this->nf_cooperados_id);
    
        // returns the associated object
        return $this->nf_cooperados;
    }
    /**
     * Method set_nf_notas_status
     * Sample of usage: $var->nf_notas_status = $object;
     * @param $object Instance of NfNotasStatus
     */
    public function set_nf_notas_status(NfNotasStatus $object)
    {
        $this->nf_notas_status = $object;
        $this->nf_notas_status_id = $object->id;
    }

    /**
     * Method get_nf_notas_status
     * Sample of usage: $var->nf_notas_status->attribute;
     * @returns NfNotasStatus instance
     */
    public function get_nf_notas_status()
    {
    
        // loads the associated object
        if (empty($this->nf_notas_status))
            $this->nf_notas_status = new NfNotasStatus($this->nf_notas_status_id);
    
        // returns the associated object
        return $this->nf_notas_status;
    }
    /**
     * Method set_system_users
     * Sample of usage: $var->system_users = $object;
     * @param $object Instance of SystemUsers
     */
    public function set_system_users(SystemUsers $object)
    {
        $this->system_users = $object;
        $this->system_users_id = $object->id;
    }

    /**
     * Method get_system_users
     * Sample of usage: $var->system_users->attribute;
     * @returns SystemUsers instance
     */
    public function get_system_users()
    {
    
        // loads the associated object
        if (empty($this->system_users))
            $this->system_users = new SystemUsers($this->system_users_id);
    
        // returns the associated object
        return $this->system_users;
    }

    /**
     * Method getNfHistoricos
     */
    public function getNfHistoricos()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_notas_id', '=', $this->id));
        return NfHistorico::getObjects( $criteria );
    }

    public function set_nf_historico_nf_competencias_to_string($nf_historico_nf_competencias_to_string)
    {
        if(is_array($nf_historico_nf_competencias_to_string))
        {
            $values = NfCompetencias::where('id', 'in', $nf_historico_nf_competencias_to_string)->getIndexedArray('id', 'id');
            $this->nf_historico_nf_competencias_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_historico_nf_competencias_to_string = $nf_historico_nf_competencias_to_string;
        }

        $this->vdata['nf_historico_nf_competencias_to_string'] = $this->nf_historico_nf_competencias_to_string;
    }

    public function get_nf_historico_nf_competencias_to_string()
    {
        if(!empty($this->nf_historico_nf_competencias_to_string))
        {
            return $this->nf_historico_nf_competencias_to_string;
        }
    
        $values = NfHistorico::where('nf_notas_id', '=', $this->id)->getIndexedArray('nf_competencias_id','{nf_competencias->id}');
        return implode(', ', $values);
    }

    public function set_nf_historico_nf_cooperados_to_string($nf_historico_nf_cooperados_to_string)
    {
        if(is_array($nf_historico_nf_cooperados_to_string))
        {
            $values = NfCooperados::where('id', 'in', $nf_historico_nf_cooperados_to_string)->getIndexedArray('id', 'id');
            $this->nf_historico_nf_cooperados_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_historico_nf_cooperados_to_string = $nf_historico_nf_cooperados_to_string;
        }

        $this->vdata['nf_historico_nf_cooperados_to_string'] = $this->nf_historico_nf_cooperados_to_string;
    }

    public function get_nf_historico_nf_cooperados_to_string()
    {
        if(!empty($this->nf_historico_nf_cooperados_to_string))
        {
            return $this->nf_historico_nf_cooperados_to_string;
        }
    
        $values = NfHistorico::where('nf_notas_id', '=', $this->id)->getIndexedArray('nf_cooperados_id','{nf_cooperados->id}');
        return implode(', ', $values);
    }

    public function set_nf_historico_nf_notas_to_string($nf_historico_nf_notas_to_string)
    {
        if(is_array($nf_historico_nf_notas_to_string))
        {
            $values = NfNotas::where('id', 'in', $nf_historico_nf_notas_to_string)->getIndexedArray('id', 'id');
            $this->nf_historico_nf_notas_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_historico_nf_notas_to_string = $nf_historico_nf_notas_to_string;
        }

        $this->vdata['nf_historico_nf_notas_to_string'] = $this->nf_historico_nf_notas_to_string;
    }

    public function get_nf_historico_nf_notas_to_string()
    {
        if(!empty($this->nf_historico_nf_notas_to_string))
        {
            return $this->nf_historico_nf_notas_to_string;
        }
    
        $values = NfHistorico::where('nf_notas_id', '=', $this->id)->getIndexedArray('nf_notas_id','{nf_notas->id}');
        return implode(', ', $values);
    }

    public function set_nf_historico_system_users_to_string($nf_historico_system_users_to_string)
    {
        if(is_array($nf_historico_system_users_to_string))
        {
            $values = SystemUsers::where('id', 'in', $nf_historico_system_users_to_string)->getIndexedArray('name', 'name');
            $this->nf_historico_system_users_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_historico_system_users_to_string = $nf_historico_system_users_to_string;
        }

        $this->vdata['nf_historico_system_users_to_string'] = $this->nf_historico_system_users_to_string;
    }

    public function get_nf_historico_system_users_to_string()
    {
        if(!empty($this->nf_historico_system_users_to_string))
        {
            return $this->nf_historico_system_users_to_string;
        }
    
        $values = NfHistorico::where('nf_notas_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

