<?php

class NfHistorico extends TRecord
{
    const TABLENAME  = 'nf_historico';
    const PRIMARYKEY = 'id';
    const IDPOLICY   =  'serial'; // {max, serial}

    const CREATEDAT  = 'data_criacao';
    const UPDATEDAT  = 'data_alteracao';

    private NfCompetencias $nf_competencias;
    private NfCooperados $nf_cooperados;
    private NfNotas $nf_notas;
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
        parent::addAttribute('nf_cooperados_id');
        parent::addAttribute('nf_notas_id');
        parent::addAttribute('system_users_id');
        parent::addAttribute('acao');
        parent::addAttribute('origem');
        parent::addAttribute('descricao');
            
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
     * Method set_nf_notas
     * Sample of usage: $var->nf_notas = $object;
     * @param $object Instance of NfNotas
     */
    public function set_nf_notas(NfNotas $object)
    {
        $this->nf_notas = $object;
        $this->nf_notas_id = $object->id;
    }

    /**
     * Method get_nf_notas
     * Sample of usage: $var->nf_notas->attribute;
     * @returns NfNotas instance
     */
    public function get_nf_notas()
    {
    
        // loads the associated object
        if (empty($this->nf_notas))
            $this->nf_notas = new NfNotas($this->nf_notas_id);
    
        // returns the associated object
        return $this->nf_notas;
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

    
}

