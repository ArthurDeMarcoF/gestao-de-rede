<?php

class NfCompetencias extends TRecord
{
    const TABLENAME  = 'nf_competencias';
    const PRIMARYKEY = 'id';
    const IDPOLICY   =  'serial'; // {max, serial}

    const CREATEDAT  = 'data_criacao';
    const UPDATEDAT  = 'data_alteracao';

    private NfCompetenciasStatus $nf_competencias_status;
    private SystemUsers $system_users;

    

    /**
     * Constructor method
     */
    public function __construct($id = NULL, $callObjectLoad = TRUE)
    {
        parent::__construct($id, $callObjectLoad);
        parent::addAttribute('data_criacao');
        parent::addAttribute('data_alteracao');
        parent::addAttribute('nf_competencias_status_id');
        parent::addAttribute('competencia');
        parent::addAttribute('data_limite');
        parent::addAttribute('data_encerramento');
        parent::addAttribute('observacao');
        parent::addAttribute('system_users_id');
            
    }

    /**
     * Method set_nf_competencias_status
     * Sample of usage: $var->nf_competencias_status = $object;
     * @param $object Instance of NfCompetenciasStatus
     */
    public function set_nf_competencias_status(NfCompetenciasStatus $object)
    {
        $this->nf_competencias_status = $object;
        $this->nf_competencias_status_id = $object->id;
    }

    /**
     * Method get_nf_competencias_status
     * Sample of usage: $var->nf_competencias_status->attribute;
     * @returns NfCompetenciasStatus instance
     */
    public function get_nf_competencias_status()
    {
    
        // loads the associated object
        if (empty($this->nf_competencias_status))
            $this->nf_competencias_status = new NfCompetenciasStatus($this->nf_competencias_status_id);
    
        // returns the associated object
        return $this->nf_competencias_status;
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
     * Method getNfCooperadoss
     */
    public function getNfCooperadoss()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_competencias_id', '=', $this->id));
        return NfCooperados::getObjects( $criteria );
    }
    /**
     * Method getNfHistoricos
     */
    public function getNfHistoricos()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_competencias_id', '=', $this->id));
        return NfHistorico::getObjects( $criteria );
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
    
        $values = NfCooperados::where('nf_competencias_id', '=', $this->id)->getIndexedArray('nf_competencias_id','{nf_competencias->id}');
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
    
        $values = NfCooperados::where('nf_competencias_id', '=', $this->id)->getIndexedArray('nf_cooperados_status_id','{nf_cooperados_status->id}');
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
    
        $values = NfCooperados::where('nf_competencias_id', '=', $this->id)->getIndexedArray('cooperados_id','{cooperados->nome}');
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
    
        $values = NfCooperados::where('nf_competencias_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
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
    
        $values = NfHistorico::where('nf_competencias_id', '=', $this->id)->getIndexedArray('nf_competencias_id','{nf_competencias->id}');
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
    
        $values = NfHistorico::where('nf_competencias_id', '=', $this->id)->getIndexedArray('nf_cooperados_id','{nf_cooperados->id}');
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
    
        $values = NfHistorico::where('nf_competencias_id', '=', $this->id)->getIndexedArray('nf_notas_id','{nf_notas->id}');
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
    
        $values = NfHistorico::where('nf_competencias_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

