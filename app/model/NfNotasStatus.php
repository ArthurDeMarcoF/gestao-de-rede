<?php

class NfNotasStatus extends TRecord
{
    const TABLENAME  = 'nf_notas_status';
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
     * Method getNfNotass
     */
    public function getNfNotass()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_notas_status_id', '=', $this->id));
        return NfNotas::getObjects( $criteria );
    }

    public function set_nf_notas_nf_cooperados_to_string($nf_notas_nf_cooperados_to_string)
    {
        if(is_array($nf_notas_nf_cooperados_to_string))
        {
            $values = NfCooperados::where('id', 'in', $nf_notas_nf_cooperados_to_string)->getIndexedArray('id', 'id');
            $this->nf_notas_nf_cooperados_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_notas_nf_cooperados_to_string = $nf_notas_nf_cooperados_to_string;
        }

        $this->vdata['nf_notas_nf_cooperados_to_string'] = $this->nf_notas_nf_cooperados_to_string;
    }

    public function get_nf_notas_nf_cooperados_to_string()
    {
        if(!empty($this->nf_notas_nf_cooperados_to_string))
        {
            return $this->nf_notas_nf_cooperados_to_string;
        }
    
        $values = NfNotas::where('nf_notas_status_id', '=', $this->id)->getIndexedArray('nf_cooperados_id','{nf_cooperados->id}');
        return implode(', ', $values);
    }

    public function set_nf_notas_nf_notas_status_to_string($nf_notas_nf_notas_status_to_string)
    {
        if(is_array($nf_notas_nf_notas_status_to_string))
        {
            $values = NfNotasStatus::where('id', 'in', $nf_notas_nf_notas_status_to_string)->getIndexedArray('id', 'id');
            $this->nf_notas_nf_notas_status_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_notas_nf_notas_status_to_string = $nf_notas_nf_notas_status_to_string;
        }

        $this->vdata['nf_notas_nf_notas_status_to_string'] = $this->nf_notas_nf_notas_status_to_string;
    }

    public function get_nf_notas_nf_notas_status_to_string()
    {
        if(!empty($this->nf_notas_nf_notas_status_to_string))
        {
            return $this->nf_notas_nf_notas_status_to_string;
        }
    
        $values = NfNotas::where('nf_notas_status_id', '=', $this->id)->getIndexedArray('nf_notas_status_id','{nf_notas_status->id}');
        return implode(', ', $values);
    }

    public function set_nf_notas_system_users_to_string($nf_notas_system_users_to_string)
    {
        if(is_array($nf_notas_system_users_to_string))
        {
            $values = SystemUsers::where('id', 'in', $nf_notas_system_users_to_string)->getIndexedArray('name', 'name');
            $this->nf_notas_system_users_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_notas_system_users_to_string = $nf_notas_system_users_to_string;
        }

        $this->vdata['nf_notas_system_users_to_string'] = $this->nf_notas_system_users_to_string;
    }

    public function get_nf_notas_system_users_to_string()
    {
        if(!empty($this->nf_notas_system_users_to_string))
        {
            return $this->nf_notas_system_users_to_string;
        }
    
        $values = NfNotas::where('nf_notas_status_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

