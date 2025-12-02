// SPDX-License-Identifier: MIT
pragma solidity ^0.8.0;

contract VotingSystem {
    address public admin;
    string public votingTitle;
    uint public votingDuration;
    uint public votingStartTime;
    uint public votingEndTime;
    bool public votingOpen;
    bool public votingStarted;
    
    uint public candidatesCount;
    uint public totalVotes;
    
    struct Candidate {
        uint id;
        string name;
        uint voteCount;
        bool exists;
    }
    
    struct Voter {
        bool registered;
        bool approved;
        bool rejected;
        bool hasVoted;
    }
    
    mapping(uint => Candidate) public candidates;
    mapping(address => Voter) public voters;
    mapping(string => bool) private candidateNames;
    
    address[] public pendingVotersList;
    address[] public approvedVotersList;
    address[] public rejectedVotersList;
    
    event VotingCreated(string title, uint duration);
    event CandidateAdded(uint id, string name);
    event CandidateRemoved(uint candidateId);
    event CandidateUpdated(uint candidateId, string newName);
    event CandidatesReset();
    event VoterRegistered(address voter);
    event VoterApproved(address voter);
    event VoterRejected(address voter);
    event VoteCast(address voter, uint candidateId);
    event VotingClosed();
    event VotingStarted();
    
    modifier onlyAdmin() {
        require(msg.sender == admin, "Seul l'admin peut faire cela");
        _;
    }
    
    modifier votingNotStarted() {
        require(!votingStarted, "Le vote a deja commence");
        _;
    }
    
    modifier votingActive() {
        require(votingStarted, "Le vote n'a pas encore commence");
        require(votingOpen, "Le vote est ferme");
        require(block.timestamp < votingEndTime, "Le vote est termine");
        _;
    }
    
    constructor() {
        admin = msg.sender;
        votingStarted = false;
        votingOpen = false;
    }
    
    // Créer un nouveau vote
    // Créer un nouveau vote (avec réinitialisation complète)
function createVoting(string memory _title, uint _durationMinutes) public onlyAdmin {
    require(bytes(_title).length > 0, "Titre vide");
    require(_durationMinutes > 0, "Duree invalide");
    
    // Vérifier qu'aucun vote n'est en cours
    require(!votingOpen, "Un vote est deja en cours");
    
    // ============ RÉINITIALISATION COMPLÈTE ============
    
    // 1. Réinitialiser les données de vote
    votingTitle = _title;
    votingDuration = _durationMinutes * 1 minutes;
    votingStarted = false;
    votingOpen = false;
    votingStartTime = 0;
    votingEndTime = 0;
    totalVotes = 0;
    
    // 2. Supprimer TOUS les candidats existants
    for (uint i = 1; i <= candidatesCount; i++) {
        if (candidates[i].exists) {
            // Supprimer le nom de la liste des noms
            delete candidateNames[candidates[i].name];
            // Supprimer le candidat
            delete candidates[i];
        }
    }
    candidatesCount = 0;
    
    // 3. Réinitialiser l'état des votants (mais garder les adresses enregistrées)
    // Option A : Garder les adresses mais réinitialiser les états
    for (uint i = 0; i < approvedVotersList.length; i++) {
        address voterAddress = approvedVotersList[i];
        voters[voterAddress].approved = false;
        voters[voterAddress].hasVoted = false;
        // Les remettre en attente pour le nouveau vote
        pendingVotersList.push(voterAddress);
    }
    
    // Vider les listes
    delete approvedVotersList;
    delete rejectedVotersList;
    // Note: pendingVotersList contient maintenant tous les anciens votants approuvés
    
    // OU Option B : Tout réinitialiser complètement
    // delete pendingVotersList;
    // delete approvedVotersList;
    // delete rejectedVotersList;
    // (À choisir selon votre logique métier)
    
    emit VotingCreated(_title, _durationMinutes);
    emit CandidatesReset(); // Nouvel événement
}
    
    // Démarrer le vote
    function startVoting() public onlyAdmin {
        require(!votingStarted, "Le vote a deja commence");
        require(candidatesCount > 0, "Ajoutez des candidats d'abord");
        require(approvedVotersList.length > 0, "Aucun votant valide");
        require(votingDuration > 0, "Duree de vote non definie");
        
        votingStarted = true;
        votingOpen = true;
        votingStartTime = block.timestamp;
        votingEndTime = block.timestamp + votingDuration;
        
        emit VotingStarted();
    }
    
    // Ajouter un candidat
    function addCandidate(string memory _name) public onlyAdmin {
        require(!votingOpen, "Impossible d'ajouter un candidat pendant le vote");
        require(bytes(_name).length > 0, "Nom vide");
        require(!candidateNames[_name], "Candidat deja existe");
        
        candidatesCount++;
        candidates[candidatesCount] = Candidate(candidatesCount, _name, 0, true);
        candidateNames[_name] = true;
        
        emit CandidateAdded(candidatesCount, _name);
    }
    
    // Supprimer un candidat
    function removeCandidate(uint _candidateId) public onlyAdmin {
        require(_candidateId > 0 && _candidateId <= candidatesCount, "Candidat invalide");
        require(candidates[_candidateId].exists, "Candidat n'existe pas");
        require(!votingOpen, "Impossible pendant le vote");
        
        // Supprimer le nom de la liste des noms
        delete candidateNames[candidates[_candidateId].name];
        
        // Si ce n'est pas le dernier candidat, déplacer le dernier à la position supprimée
        if (_candidateId != candidatesCount) {
            candidates[_candidateId] = candidates[candidatesCount];
            candidates[_candidateId].id = _candidateId;
        }
        
        // Supprimer le dernier élément
        delete candidates[candidatesCount];
        candidatesCount--;
        
        emit CandidateRemoved(_candidateId);
    }
    
    // Modifier un candidat
    function updateCandidate(uint _candidateId, string memory _newName) public onlyAdmin {
        require(_candidateId > 0 && _candidateId <= candidatesCount, "Candidat invalide");
        require(candidates[_candidateId].exists, "Candidat n'existe pas");
        require(!votingOpen, "Impossible pendant le vote");
        require(bytes(_newName).length > 0, "Nom vide");
        require(!candidateNames[_newName], "Nom deja utilise");
        
        // Supprimer l'ancien nom
        delete candidateNames[candidates[_candidateId].name];
        
        // Mettre à jour le nom
        candidates[_candidateId].name = _newName;
        candidateNames[_newName] = true;
        
        emit CandidateUpdated(_candidateId, _newName);
    }
    
    // Réinitialiser tous les candidats
    function resetCandidates() public onlyAdmin {
        require(!votingOpen, "Impossible pendant le vote");
        
        // Réinitialiser tous les candidats
        for (uint i = 1; i <= candidatesCount; i++) {
            if (candidates[i].exists) {
                delete candidateNames[candidates[i].name];
                delete candidates[i];
            }
        }
        candidatesCount = 0;
        
        emit CandidatesReset();
    }
    
    // Enregistrer un votant
    function registerVoter(address _voter) public onlyAdmin {
        require(!votingOpen, "Impossible d'enregistrer un votant pendant le vote");
        require(_voter != address(0), "Adresse invalide");
        require(!voters[_voter].registered, "Votant deja enregistre");
        
        voters[_voter] = Voter({
            registered: true,
            approved: false,
            rejected: false,
            hasVoted: false
        });
        
        pendingVotersList.push(_voter);
        
        emit VoterRegistered(_voter);
    }
    
    // Approuver un votant
    function approveVoter(address _voter) public onlyAdmin {
        require(!votingOpen, "Impossible d'approuver un votant pendant le vote");
        require(voters[_voter].registered, "Votant non enregistre");
        require(!voters[_voter].approved, "Votant deja approuve");
        require(!voters[_voter].rejected, "Votant deja rejete");
        
        voters[_voter].approved = true;
        approvedVotersList.push(_voter);
        
        // Retirer de la liste des en attente
        _removeFromPendingList(_voter);
        
        emit VoterApproved(_voter);
    }
    
    // Rejeter un votant
    function rejectVoter(address _voter) public onlyAdmin {
        require(!votingOpen, "Impossible de rejeter un votant pendant le vote");
        require(voters[_voter].registered, "Votant non enregistre");
        require(!voters[_voter].approved, "Votant deja approuve");
        require(!voters[_voter].rejected, "Votant deja rejete");
        
        voters[_voter].rejected = true;
        rejectedVotersList.push(_voter);
        
        // Retirer de la liste des en attente
        _removeFromPendingList(_voter);
        
        emit VoterRejected(_voter);
    }
    
    // Fonction interne pour retirer de la liste des en attente
    function _removeFromPendingList(address _voter) internal {
        for (uint i = 0; i < pendingVotersList.length; i++) {
            if (pendingVotersList[i] == _voter) {
                pendingVotersList[i] = pendingVotersList[pendingVotersList.length - 1];
                pendingVotersList.pop();
                break;
            }
        }
    }
    
    // Voter
    function vote(uint _candidateId) public votingActive {
        require(voters[msg.sender].registered, "Votant non enregistre");
        require(voters[msg.sender].approved, "Votant non valide");
        require(!voters[msg.sender].rejected, "Votant rejete");
        require(!voters[msg.sender].hasVoted, "Votant a deja vote");
        require(_candidateId > 0 && _candidateId <= candidatesCount, "Candidat invalide");
        require(candidates[_candidateId].exists, "Candidat n'existe pas");
        
        voters[msg.sender].hasVoted = true;
        candidates[_candidateId].voteCount++;
        totalVotes++;
        
        emit VoteCast(msg.sender, _candidateId);
    }
    
    // Fermer le vote
    function closeVoting() public onlyAdmin {
        require(votingOpen, "Vote deja ferme");
        
        votingOpen = false;
        emit VotingClosed();
    }
    
    // Fermeture d'urgence
    function emergencyClose() public onlyAdmin {
        votingOpen = false;
        votingStarted = false;
        emit VotingClosed();
    }
    
    // === FONCTIONS DE LECTURE ===
    
    function getPendingVoters() public view returns (address[] memory) {
        return pendingVotersList;
    }
    
    function getApprovedVoters() public view returns (address[] memory) {
        return approvedVotersList;
    }
    
    function getRejectedVoters() public view returns (address[] memory) {
        return rejectedVotersList;
    }
    
    function getTotalRegisteredVoters() public view returns (uint) {
        return pendingVotersList.length + approvedVotersList.length + rejectedVotersList.length;
    }
    
    function getApprovedVotersCount() public view returns (uint) {
        return approvedVotersList.length;
    }
    
    function getCandidateInfo(uint _candidateId) public view returns (uint id, string memory name, uint voteCount, bool exists) {
        require(_candidateId > 0 && _candidateId <= candidatesCount, "Candidat invalide");
        Candidate memory candidate = candidates[_candidateId];
        return (candidate.id, candidate.name, candidate.voteCount, candidate.exists);
    }
    
    function getAllCandidates() public view returns (Candidate[] memory) {
        Candidate[] memory allCandidates = new Candidate[](candidatesCount);
        uint count = 0;
        
        for (uint i = 1; i <= candidatesCount; i++) {
            if (candidates[i].exists) {
                allCandidates[count] = candidates[i];
                count++;
            }
        }
        
        // Ajuster la taille du tableau si nécessaire
        if (count < candidatesCount) {
            assembly {
                mstore(allCandidates, count)
            }
        }
        
        return allCandidates;
    }
    
    function isVoterRegistered(address _voter) public view returns (bool) {
        return voters[_voter].registered;
    }
    
    function isVoterApproved(address _voter) public view returns (bool) {
        return voters[_voter].approved;
    }
    
    function isVoterRejected(address _voter) public view returns (bool) {
        return voters[_voter].rejected;
    }
    
    function hasVoterVoted(address _voter) public view returns (bool) {
        return voters[_voter].hasVoted;
    }
    
    function getVotingStatus() public view returns (string memory) {
        if (!votingStarted) return "Not Started";
        if (votingOpen && block.timestamp < votingEndTime) return "Active";
        if (votingOpen && block.timestamp >= votingEndTime) return "Ended";
        return "Closed";
    }
    
    function getVotingTimeRemaining() public view returns (uint) {
        if (!votingOpen || block.timestamp >= votingEndTime) {
            return 0;
        }
        return votingEndTime - block.timestamp;
    }
    
    function getVoterInfo(address _voter) public view returns (bool registered, bool approved, bool rejected, bool hasVoted) {
        Voter memory voter = voters[_voter];
        return (voter.registered, voter.approved, voter.rejected, voter.hasVoted);
    }
    
    // Fonction pour vérifier si le vote est toujours actif
    function isVotingActive() public view returns (bool) {
        return votingStarted && votingOpen && block.timestamp < votingEndTime;
    }
    
    // Fonction pour obtenir les résultats (accessible même après la fermeture)
    function getResults() public view returns (Candidate[] memory) {
        require(!votingOpen || block.timestamp >= votingEndTime, "Le vote est encore en cours");
        return getAllCandidates();
    }
}