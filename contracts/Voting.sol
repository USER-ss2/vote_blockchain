// SPDX-License-Identifier: MIT
pragma solidity ^0.8.0;

contract Voting {
    struct Candidate {
        uint id;
        string name;
        uint voteCount;
    }

    address public admin;
    string public votingTitle;
    bool public votingOpen;
    uint public votingStartTime;
    uint public votingEndTime;

    mapping(uint => Candidate) public candidates;
    mapping(address => bool) public hasVoted;
    mapping(address => bool) public isRegistered;

    uint public candidatesCount;
    uint public totalVotes;

    event VotingCreated(string title, uint startTime, uint endTime);
    event CandidateAdded(uint id, string name);
    event VoterRegistered(address voter);
    event VoteCast(address voter, uint candidateId);
    event VotingClosed(uint winningCandidateId, string winnerName, uint voteCount);

    modifier onlyAdmin() {
        require(msg.sender == admin, "Seul l'admin peut executer cette fonction");
        _;
    }

    modifier votingIsOpen() {
        require(votingOpen, "Le vote n'est pas ouvert");
        require(block.timestamp >= votingStartTime, "Le vote n'a pas encore commence");
        require(block.timestamp <= votingEndTime, "Le vote est termine");
        _;
    }

    modifier hasNotVoted() {
        require(!hasVoted[msg.sender], "Vous avez deja vote");
        _;
    }

    modifier isAuthorized() {
        require(isRegistered[msg.sender], "Vous n'etes pas autorise a voter");
        _;
    }

    constructor() {
        admin = msg.sender;
    }

    function createVoting(string memory _title, uint _durationInMinutes) public onlyAdmin {
        require(!votingOpen, "Un vote est deja en cours");
        votingTitle = _title;
        votingStartTime = block.timestamp;
        votingEndTime = block.timestamp + (_durationInMinutes * 1 minutes);
        votingOpen = true;
        candidatesCount = 0;
        totalVotes = 0;
        emit VotingCreated(_title, votingStartTime, votingEndTime);
    }

    function addCandidate(string memory _name) public onlyAdmin {
        require(votingOpen, "Aucun vote en cours");
        candidatesCount++;
        candidates[candidatesCount] = Candidate(candidatesCount, _name, 0);
        emit CandidateAdded(candidatesCount, _name);
    }

    function registerVoter(address _voter) public onlyAdmin {
        require(!isRegistered[_voter], "Votant deja enregistre");
        require(_voter != address(0), "Adresse invalide");
        isRegistered[_voter] = true;
        emit VoterRegistered(_voter);
    }

    function vote(uint _candidateId) public votingIsOpen hasNotVoted isAuthorized {
        require(_candidateId > 0 && _candidateId <= candidatesCount, "Candidat invalide");
        hasVoted[msg.sender] = true;
        candidates[_candidateId].voteCount++;
        totalVotes++;
        emit VoteCast(msg.sender, _candidateId);
    }

    function closeVoting() public onlyAdmin {
        require(votingOpen, "Le vote n'est pas ouvert");
        votingOpen = false;

        uint winningVoteCount = 0;
        uint winningCandidateId = 0;

        for (uint i = 1; i <= candidatesCount; i++) {
            if (candidates[i].voteCount > winningVoteCount) {
                winningVoteCount = candidates[i].voteCount;
                winningCandidateId = i;
            }
        }

        if (winningCandidateId > 0) {
            emit VotingClosed(winningCandidateId, candidates[winningCandidateId].name, winningVoteCount);
        }
    }
}
