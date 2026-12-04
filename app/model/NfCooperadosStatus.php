<?php

class NfCooperadosStatus extends TRecord
{
    const TABLENAME  = 'nf_cooperados_status';
    const PRIMARYKEY = 'id';
    const IDPOLICY   =  'serial'; // {max, serial}

    const CREATEDAT  = 'data_criacao';
    const UPDATEDAT  = 'data_alteracao';

    

    /**
     * Constructor method
     */
    public function __construct($id = NULL, $callObjectLoad = TRUE)
    {
        parent::__construct($id, $callObjectLoad);
        parent::addAttribute('data_criacao');
        parent::addAttribute('data_alteracao');
        parent::addAttribute('nome');
        parent::addAttribute('cor');
            
    }

    /**
     * Method getNfCooperadoss
     */
    public function getNfCooperadoss()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_cooperados_status_id', '=', $this->id));
        return NfCooperados::getObjects( $criteria );
    }

    public function set_nf_cooperados_nf_competencias_to_string($nf_cooperados_nf_competencias_to_string)
    {
        if(is_array($nf_cooperados_nf_competencias_to_string))
        {
            $values = NfCompetencias::where('id', 'in', $nf_cooperados_nf_competencias_to_string)->getIndexedArray('id', 'id');
            $this->nf_cooperados_nf_competencias_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_cooperados_nf_competencias_to_string = $nf_cooperados_nf_competencias_to_string;
        }

        $this->vdata['nf_cooperados_nf_competencias_to_string'] = $this->nf_cooperados_nf_competencias_to_string;
    }

    public function get_nf_cooperados_nf_competencias_to_string()
    {
        if(!empty($this->nf_cooperados_nf_competencias_to_string))
        {
            return $this->nf_cooperados_nf_competencias_to_string;
        }
    
        $values = NfCooperados::where('nf_cooperados_status_id', '=', $this->id)->getIndexedArray('nf_competencias_id','{nf_competencias->id}');
        return implode(', ', $values);
    }

    public function set_nf_cooperados_nf_cooperados_status_to_string($nf_cooperados_nf_cooperados_status_to_string)
    {
        if(is_array($nf_cooperados_nf_cooperados_status_to_string))
        {
            $values = NfCooperadosStatus::where('id', 'in', $nf_cooperados_nf_cooperados_status_to_string)->getIndexedArray('id', 'id');
            $this->nf_cooperados_nf_cooperados_status_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_cooperados_nf_cooperados_status_to_string = $nf_cooperados_nf_cooperados_status_to_string;
        }

        $this->vdata['nf_cooperados_nf_cooperados_status_to_string'] = $this->nf_cooperados_nf_cooperados_status_to_string;
    }

    public function get_nf_cooperados_nf_cooperados_status_to_string()
    {
        if(!empty($this->nf_cooperados_nf_cooperados_status_to_string))
        {
            return $this->nf_cooperados_nf_cooperados_status_to_string;
        }
    
        $values = NfCooperados::where('nf_cooperados_status_id', '=', $this->id)->getIndexedArray('nf_cooperados_status_id','{nf_cooperados_status->id}');
        return implode(', ', $values);
    }

    public function set_nf_cooperados_cooperados_to_string($nf_cooperados_cooperados_to_string)
    {
        if(is_array($nf_cooperados_cooperados_to_string))
        {
            $values = Cooperados::where('id', 'in', $nf_cooperados_cooperados_to_string)->getIndexedArray('nome', 'nome');
            $this->nf_cooperados_cooperados_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_cooperados_cooperados_to_string = $nf_cooperados_cooperados_to_string;
        }

        $this->vdata['nf_cooperados_cooperados_to_string'] = $this->nf_cooperados_cooperados_to_string;
    }

    public function get_nf_cooperados_cooperados_to_string()
    {
        if(!empty($this->nf_cooperados_cooperados_to_string))
        {
            return $this->nf_cooperados_cooperados_to_string;
        }
    
        $values = NfCooperados::where('nf_cooperados_status_id', '=', $this->id)->getIndexedArray('cooperados_id','{cooperados->nome}');
        return implode(', ', $values);
    }

    public function set_nf_cooperados_system_users_to_string($nf_cooperados_system_users_to_string)
    {
        if(is_array($nf_cooperados_system_users_to_string))
        {
            $values = SystemUsers::where('id', 'in', $nf_cooperados_system_users_to_string)->getIndexedArray('name', 'name');
            $this->nf_cooperados_system_users_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_cooperados_system_users_to_string = $nf_cooperados_system_users_to_string;
        }

        $this->vdata['nf_cooperados_system_users_to_string'] = $this->nf_cooperados_system_users_to_string;
    }

    public function get_nf_cooperados_system_users_to_string()
    {
        if(!empty($this->nf_cooperados_system_users_to_string))
        {
            return $this->nf_cooperados_system_users_to_string;
        }
    
        $values = NfCooperados::where('nf_cooperados_status_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

