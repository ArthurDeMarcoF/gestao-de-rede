<?php

class NfCompetenciasStatus extends TRecord
{
    const TABLENAME  = 'nf_competencias_status';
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
     * Method getNfCompetenciass
     */
    public function getNfCompetenciass()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_competencias_status_id', '=', $this->id));
        return NfCompetencias::getObjects( $criteria );
    }

    public function set_nf_competencias_nf_competencias_status_to_string($nf_competencias_nf_competencias_status_to_string)
    {
        if(is_array($nf_competencias_nf_competencias_status_to_string))
        {
            $values = NfCompetenciasStatus::where('id', 'in', $nf_competencias_nf_competencias_status_to_string)->getIndexedArray('id', 'id');
            $this->nf_competencias_nf_competencias_status_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_competencias_nf_competencias_status_to_string = $nf_competencias_nf_competencias_status_to_string;
        }

        $this->vdata['nf_competencias_nf_competencias_status_to_string'] = $this->nf_competencias_nf_competencias_status_to_string;
    }

    public function get_nf_competencias_nf_competencias_status_to_string()
    {
        if(!empty($this->nf_competencias_nf_competencias_status_to_string))
        {
            return $this->nf_competencias_nf_competencias_status_to_string;
        }
    
        $values = NfCompetencias::where('nf_competencias_status_id', '=', $this->id)->getIndexedArray('nf_competencias_status_id','{nf_competencias_status->id}');
        return implode(', ', $values);
    }

    public function set_nf_competencias_system_users_to_string($nf_competencias_system_users_to_string)
    {
        if(is_array($nf_competencias_system_users_to_string))
        {
            $values = SystemUsers::where('id', 'in', $nf_competencias_system_users_to_string)->getIndexedArray('name', 'name');
            $this->nf_competencias_system_users_to_string = implode(', ', $values);
        }
        else
        {
            $this->nf_competencias_system_users_to_string = $nf_competencias_system_users_to_string;
        }

        $this->vdata['nf_competencias_system_users_to_string'] = $this->nf_competencias_system_users_to_string;
    }

    public function get_nf_competencias_system_users_to_string()
    {
        if(!empty($this->nf_competencias_system_users_to_string))
        {
            return $this->nf_competencias_system_users_to_string;
        }
    
        $values = NfCompetencias::where('nf_competencias_status_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

