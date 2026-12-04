<?php

class NfCooperados extends TRecord
{
    const TABLENAME  = 'nf_cooperados';
    const PRIMARYKEY = 'id';
    const IDPOLICY   =  'serial'; // {max, serial}

    const CREATEDAT  = 'data_criacao';
    const UPDATEDAT  = 'data_alteracao';

    private NfCompetencias $nf_competencias;
    private NfCooperadosStatus $nf_cooperados_status;
    private Cooperados $cooperados;
    private SystemUsers $system_users;

    

    /**
     * Constructor method
     */
    public function __construct($id = NULL, $callObjectLoad = TRUE)
    {
        parent::__construct($id, $callObjectLoad);
        parent::addAttribute('data_criacao');
        parent::addAttribute('data_alteracao');
        parent::addAttribute('nf_competencias_id');
        parent::addAttribute('nf_cooperados_status_id');
        parent::addAttribute('cooperados_id');
        parent::addAttribute('data_entrega');
        parent::addAttribute('data_conclusao');
        parent::addAttribute('system_users_id');
        parent::addAttribute('observacao');
            
    }

    /**
     * Method set_nf_competencias
     * Sample of usage: $var->nf_competencias = $object;
     * @param $object Instance of NfCompetencias
     */
    public function set_nf_competencias(NfCompetencias $object)
    {
        $this->nf_competencias = $object;
        $this->nf_competencias_id = $object->id;
    }

    /**
     * Method get_nf_competencias
     * Sample of usage: $var->nf_competencias->attribute;
     * @returns NfCompetencias instance
     */
    public function get_nf_competencias()
    {
    
        // loads the associated object
        if (empty($this->nf_competencias))
            $this->nf_competencias = new NfCompetencias($this->nf_competencias_id);
    
        // returns the associated object
        return $this->nf_competencias;
    }
    /**
     * Method set_nf_cooperados_status
     * Sample of usage: $var->nf_cooperados_status = $object;
     * @param $object Instance of NfCooperadosStatus
     */
    public function set_nf_cooperados_status(NfCooperadosStatus $object)
    {
        $this->nf_cooperados_status = $object;
        $this->nf_cooperados_status_id = $object->id;
    }

    /**
     * Method get_nf_cooperados_status
     * Sample of usage: $var->nf_cooperados_status->attribute;
     * @returns NfCooperadosStatus instance
     */
    public function get_nf_cooperados_status()
    {
    
        // loads the associated object
        if (empty($this->nf_cooperados_status))
            $this->nf_cooperados_status = new NfCooperadosStatus($this->nf_cooperados_status_id);
    
        // returns the associated object
        return $this->nf_cooperados_status;
    }
    /**
     * Method set_cooperados
     * Sample of usage: $var->cooperados = $object;
     * @param $object Instance of Cooperados
     */
    public function set_cooperados(Cooperados $object)
    {
        $this->cooperados = $object;
        $this->cooperados_id = $object->id;
    }

    /**
     * Method get_cooperados
     * Sample of usage: $var->cooperados->attribute;
     * @returns Cooperados instance
     */
    public function get_cooperados()
    {
    
        // loads the associated object
        if (empty($this->cooperados))
            $this->cooperados = new Cooperados($this->cooperados_id);
    
        // returns the associated object
        return $this->cooperados;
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
     * Method getNfNotass
     */
    public function getNfNotass()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_cooperados_id', '=', $this->id));
        return NfNotas::getObjects( $criteria );
    }
    /**
     * Method getNfHistoricos
     */
    public function getNfHistoricos()
    {
        $criteria = new TCriteria;
        $criteria->add(new TFilter('nf_cooperados_id', '=', $this->id));
        return NfHistorico::getObjects( $criteria );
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
    
        $values = NfNotas::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('nf_cooperados_id','{nf_cooperados->id}');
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
    
        $values = NfNotas::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('nf_notas_status_id','{nf_notas_status->id}');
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
    
        $values = NfNotas::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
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
    
        $values = NfHistorico::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('nf_competencias_id','{nf_competencias->id}');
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
    
        $values = NfHistorico::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('nf_cooperados_id','{nf_cooperados->id}');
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
    
        $values = NfHistorico::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('nf_notas_id','{nf_notas->id}');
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
    
        $values = NfHistorico::where('nf_cooperados_id', '=', $this->id)->getIndexedArray('system_users_id','{system_users->name}');
        return implode(', ', $values);
    }

    
}

