import AgentsController from "./AgentsController";
import AGUIController from "./AGUIController";

const Controllers = {
    AgentsController: Object.assign(AgentsController, AgentsController),
    AGUIController: Object.assign(AGUIController, AGUIController),
};

export default Controllers;
